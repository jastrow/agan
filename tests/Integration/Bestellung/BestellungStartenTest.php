<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use App\Bestellung\BestellungStarten;
use App\Bestellung\Bestelleingabe;
use App\Bestellung\Bestellstatus;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Bestellung\Kaeufer;
use App\Bestellung\SperrRegel;
use App\Bestellung\Sperrgrund;
use App\Entity\Bestellung;
use App\Entity\Customer;
use App\Entity\Ware;
use App\Repository\WareRepository;
use App\Repository\WarenkorbRepository;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Warenkorb\Exception\WarenkorbVoll;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class BestellungStartenTest extends KernelTestCase
{
    use BestellungServicesTrait;
    use ClockSensitiveTrait;

    private const string JETZT = '2026-06-15 10:00:00';

    protected function setUp(): void
    {
        self::mockTime(self::JETZT);
    }

    public function testStartSperrtAlleWarenSechzigMinutenMitDerNeuenBestellung(): void
    {
        $customer = CustomerFactory::createOne();
        $waren = WareFactory::createMany(3);

        $bestellung = $this->startenMit(Kaeufer::customer($customer), ...$this->eingaben(...$waren));

        self::assertSame(Bestellstatus::InBestellung, $bestellung->getStatus());
        self::assertSame($customer->getId()->toRfc4122(), $bestellung->getCustomer()?->getId()->toRfc4122());
        self::assertCount(3, $bestellung->getPositionen());
        self::assertEquals(new \DateTimeImmutable('2026-06-15 11:00:00'), $bestellung->getLaeuftAbAm());
        foreach ($waren as $ware) {
            $zeile = $this->wareZeile($ware);
            self::assertSame($bestellung->getId()->toRfc4122(), $zeile['locked_by']);
            self::assertSame('2026-06-15 11:00:00', $zeile['locked_until']);
        }
        self::assertSame(1, $this->anzahlBestellungen());
    }

    public function testGastStartOhneCustomerSperrtWaren(): void
    {
        $ware = WareFactory::createOne();

        $bestellung = $this->startenMit(Kaeufer::gast(null), ...$this->eingaben($ware));

        self::assertNull($bestellung->getCustomer());
        self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
    }

    public function testDoppelteEingabenWerdenZuEinerPositionZusammengefasst(): void
    {
        $ware = WareFactory::createOne();

        $bestellung = $this->startenMit(
            Kaeufer::gast(null),
            new Bestelleingabe($ware->getId(), 1000),
            new Bestelleingabe($ware->getId(), 1000),
        );

        self::assertCount(1, $bestellung->getPositionen());
    }

    public function testLeereEingabeWirftWarenkorbLeerUndSperrtNichts(): void
    {
        $customer = CustomerFactory::createOne();

        try {
            $this->startenMit(Kaeufer::customer($customer));
            self::fail('WarenkorbLeer erwartet.');
        } catch (WarenkorbLeer) {
            self::assertSame(0, $this->anzahlBestellungen());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nichtSperrbareWaren(): iterable
    {
        yield 'unbekannt' => ['unbekannt'];
        yield 'geloescht' => ['geloescht'];
        yield 'verkauft' => ['verkauft'];
        yield 'gesperrt' => ['gesperrt'];
    }

    #[DataProvider('nichtSperrbareWaren')]
    public function testEineNichtSperrbareWareVerhindertJedeSperre(string $grund): void
    {
        $customer = CustomerFactory::createOne();
        $frei = WareFactory::createOne();
        $unbekannteId = Uuid::v7();
        $problem = match ($grund) {
            'geloescht' => WareFactory::new()->geloescht()->create(),
            'verkauft' => WareFactory::new()->verkauft()->create(),
            'gesperrt' => WareFactory::new()->gesperrt()->create(),
            default => null,
        };
        $problemId = $problem?->getId() ?? $unbekannteId;
        $bestellungenVorher = $this->anzahlBestellungen();

        try {
            $this->startenMit(
                Kaeufer::customer($customer),
                new Bestelleingabe($frei->getId(), 1000),
                new Bestelleingabe($problemId, 1000),
            );
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (WarenNichtBestellbar $e) {
            self::assertCount(1, $e->getWaren());
            self::assertTrue($e->getWaren()[0]['wareId']->equals($problemId));
            self::assertSame(Sperrgrund::from($grund), $e->getWaren()[0]['grund']);
            self::assertSame(
                [['wareId' => $problemId->toRfc4122(), 'grund' => $grund]],
                $e->getProblemErweiterungen()['waren'],
            );
        }

        self::assertNull($this->wareZeile($frei)['locked_by']);
        self::assertSame($bestellungenVorher, $this->anzahlBestellungen());
    }

    public function testEntityManagerBleibtNachFachlicherAblehnungOffen(): void
    {
        $customer = CustomerFactory::createOne();

        try {
            $this->startenMit(Kaeufer::customer($customer), new Bestelleingabe(Uuid::v7(), 1000));
        } catch (WarenNichtBestellbar) {
        }

        self::assertTrue($this->em()->isOpen());
    }

    public function testAbgelaufeneFremdeSperreIstSperrbar(): void
    {
        $abgelaufen = WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 09:59:59'))->create();

        $bestellung = $this->startenMit(Kaeufer::gast(null), ...$this->eingaben($abgelaufen));

        self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($abgelaufen)['locked_by']);
    }

    public function testBestellpreisIstAktuellerPreisUndWarenkorbPreisBleibtGespeichert(): void
    {
        $ware = WareFactory::createOne(['preis' => 1500]);

        $bestellung = $this->startenMit(Kaeufer::gast(null), new Bestelleingabe($ware->getId(), 1000));

        $position = $bestellung->getPositionen()->first();
        self::assertNotFalse($position);
        self::assertSame(1500, $position->getPreis());
        self::assertSame(1000, $position->getWarenkorbPreis());
        self::assertSame(1500, $bestellung->getSumme());
    }

    public function testFuenfzigWarenSindErlaubt(): void
    {
        $bestellung = $this->startenMit(Kaeufer::gast(null), ...$this->eingaben(...WareFactory::createMany(50)));

        self::assertCount(50, $bestellung->getPositionen());
    }

    public function testEinundfuenfzigWarenWerdenAbgelehntOhneSperre(): void
    {
        $waren = WareFactory::createMany(51);

        try {
            $this->startenMit(Kaeufer::gast(null), ...$this->eingaben(...$waren));
            self::fail('WarenkorbVoll erwartet.');
        } catch (WarenkorbVoll) {
            self::assertSame(0, $this->anzahlBestellungen());
            self::assertNull($this->wareZeile($waren[0])['locked_by']);
        }
    }

    public function testNeustartBrichtAlteLaufendeBestellungAbUndSperrtNeu(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $alte = $this->startenMit(Kaeufer::customer($customer), ...$this->eingaben($a, $b));

        $neue = $this->startenMit(Kaeufer::customer($customer), ...$this->eingaben($a));

        self::assertFalse($alte->getId()->equals($neue->getId()));
        self::assertSame(Bestellstatus::Abgebrochen, $alte->getStatus());
        self::assertSame($neue->getId()->toRfc4122(), $this->wareZeile($a)['locked_by']);
        self::assertNull($this->wareZeile($b)['locked_by']);
        self::assertSame(1, $this->anzahlLaufender($customer));
    }

    public function testNeustartMitKonfliktLaesstAlteBestellungBestehen(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $alte = $this->startenMit(Kaeufer::customer($customer), ...$this->eingaben($a));
        $fremd = WareFactory::new()->gesperrt()->create();

        try {
            $this->startenMit(Kaeufer::customer($customer), ...$this->eingaben($a, $fremd));
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (WarenNichtBestellbar) {
            self::assertSame(Bestellstatus::InBestellung, $alte->getStatus());
            self::assertSame($alte->getId()->toRfc4122(), $this->wareZeile($a)['locked_by']);
            self::assertSame(1, $this->anzahlLaufender($customer));
        }
    }

    public function testGastNeustartMitSessionIdBrichtAlteBestellungAb(): void
    {
        $a = WareFactory::createOne();
        $alte = $this->startenMit(Kaeufer::gast(null), ...$this->eingaben($a));

        $neue = $this->startenMit(Kaeufer::gast($alte->getId()), ...$this->eingaben($a));

        self::assertSame(Bestellstatus::Abgebrochen, $alte->getStatus());
        self::assertSame($neue->getId()->toRfc4122(), $this->wareZeile($a)['locked_by']);
    }

    public function testGastNeustartIgnoriertFremdeBestellungDesCustomers(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $customerBestellung = $this->startenMit(Kaeufer::customer($customer), ...$this->eingaben($a));

        try {
            $this->startenMit(Kaeufer::gast($customerBestellung->getId()), ...$this->eingaben($a));
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (WarenNichtBestellbar) {
            self::assertSame(Bestellstatus::InBestellung, $customerBestellung->getStatus());
        }
    }

    public function testVeralteteRevisionWirftBestellungKonfliktOhneSperre(): void
    {
        $ware = WareFactory::createOne();
        $fremd = BestellungFactory::createOne();
        // Die Ware liegt mit alter Revision im EntityManager; ein paralleler Request hat sie inzwischen gesperrt.
        $this->connection()->executeStatement(
            'UPDATE ware SET revision = revision + 1, locked_by = ?, locked_until = ? WHERE id = ?',
            [$fremd->getId()->toRfc4122(), '2026-06-15 10:30:00', $ware->getId()->toRfc4122()],
        );
        $bestellungenVorher = $this->anzahlBestellungen();

        $this->expectException(BestellungKonflikt::class);
        try {
            $this->startenMit(Kaeufer::gast(null), ...$this->eingaben($ware));
        } finally {
            self::assertSame($bestellungenVorher, $this->anzahlBestellungen());
            $zeile = $this->wareZeile($ware);
            self::assertSame($fremd->getId()->toRfc4122(), $zeile['locked_by']);
            self::assertSame('2026-06-15 10:30:00', $zeile['locked_until']);
        }
    }

    /** @return list<Bestelleingabe> */
    private function eingaben(Ware ...$waren): array
    {
        return array_map(
            static fn (Ware $ware): Bestelleingabe => new Bestelleingabe($ware->getId(), $ware->getPreis()),
            array_values($waren),
        );
    }

    private function startenMit(Kaeufer $kaeufer, Bestelleingabe ...$eingaben): Bestellung
    {
        return $this->starter()->starten($kaeufer, array_values($eingaben));
    }

    private function anzahlBestellungen(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM bestellung');
    }

    private function anzahlLaufender(Customer $customer): int
    {
        return (int) $this->connection()->fetchOne(
            "SELECT COUNT(*) FROM bestellung WHERE customer_id = ? AND status = 'in_bestellung'",
            [$customer->getId()->toRfc4122()],
        );
    }
}
