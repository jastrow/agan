<?php

declare(strict_types=1);

namespace App\Tests\Integration\Warenkorb;

use App\Bestellung\GastBestellungSitzung;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\WareFactory;
use App\Ware\WareVerkauft;
use App\Repository\WareRepository;
use App\Warenkorb\Ansicht\AnsichtBauer;
use App\Warenkorb\Exception\WareNichtGefunden;
use App\Warenkorb\HinzufuegenRegel;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Warenkorb\Hinzufuegeergebnis;
use App\Warenkorb\SessionWarenkorb;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class SessionWarenkorbTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    private RequestStack $stack;

    public function testHinzufuegenSpeichertSnapshotUndZeitpunktSkalarInDerSession(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $ware = WareFactory::createOne(['preis' => 12345]);

        $ergebnis = $this->korb()->hinzufuegen($ware->getId());

        self::assertSame(Hinzufuegeergebnis::Neu, $ergebnis);
        self::assertSame(
            [[
                'wareId' => $ware->getId()->toRfc4122(),
                'preisSnapshot' => 12345,
                'hinzugefuegtAm' => '2026-06-15T10:00:00+00:00',
            ]],
            $this->session->get('warenkorb'),
        );
    }

    public function testErneutesHinzufuegenIstIdempotent(): void
    {
        $ware = WareFactory::createOne();
        $this->korb()->hinzufuegen($ware->getId());

        $ergebnis = $this->korb()->hinzufuegen($ware->getId());

        self::assertSame(Hinzufuegeergebnis::BereitsVorhanden, $ergebnis);
        self::assertCount(1, $this->korb()->positionen());
    }

    public function testVerkaufteWareWirdAbgelehnt(): void
    {
        $ware = WareFactory::new()->verkauft()->create();

        $this->expectException(WareVerkauft::class);

        $this->korb()->hinzufuegen($ware->getId());
    }

    public function testGeloeschteWareWirdAbgelehnt(): void
    {
        $ware = WareFactory::new()->geloescht()->create();

        $this->expectException(WareNichtGefunden::class);

        $this->korb()->hinzufuegen($ware->getId());
    }

    public function testUnbekannteWareWirdAbgelehnt(): void
    {
        $this->expectException(WareNichtGefunden::class);

        $this->korb()->hinzufuegen(Uuid::v7());
    }

    public function testEinundfuenfzigsteWareFuehrtZuWarenkorbVoll(): void
    {
        foreach (WareFactory::createMany(50) as $ware) {
            $this->korb()->hinzufuegen($ware->getId());
        }
        $weitere = WareFactory::createOne();

        try {
            $this->korb()->hinzufuegen($weitere->getId());
            self::fail('WarenkorbVoll erwartet.');
        } catch (WarenkorbVoll) {
            self::assertCount(50, $this->korb()->positionen());
        }
    }

    public function testEntfernenUndLeeren(): void
    {
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $this->korb()->hinzufuegen($a->getId());
        $this->korb()->hinzufuegen($b->getId());

        self::assertTrue($this->korb()->entfernen($a->getId()));
        self::assertFalse($this->korb()->entfernen($a->getId()));
        self::assertCount(1, $this->korb()->positionen());

        $this->korb()->leeren();
        self::assertSame([], $this->korb()->positionen());
    }

    public function testAnzeigeMitSummeUndFlagsOhnePositionId(): void
    {
        $frei = WareFactory::createOne(['preis' => 1000]);
        $weg = WareFactory::createOne(['preis' => 2000]);
        $this->korb()->hinzufuegen($frei->getId());
        $this->korb()->hinzufuegen($weg->getId());
        $weg->verkaufen(BestellungFactory::new()->bestellt()->create(), new \DateTimeImmutable('2026-01-02'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $ansicht = $this->korb()->anzeigen();

        self::assertSame(2, $ansicht->anzahl);
        self::assertSame(1000, $ansicht->summe);
        self::assertNull($ansicht->positionen[0]->positionId);
        self::assertTrue($ansicht->positionen[0]->verfuegbar);
        self::assertFalse($ansicht->positionen[1]->verfuegbar);
    }

    public function testPreisaenderungZeigtAbweichungUndSnapshotBleibt(): void
    {
        $ware = WareFactory::createOne(['preis' => 1000]);
        $this->korb()->hinzufuegen($ware->getId());
        $this->connection()->executeStatement(
            'UPDATE ware SET preis = 1500 WHERE id = ?',
            [$ware->getId()->toRfc4122()],
        );
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $ansicht = $this->korb()->anzeigen();

        self::assertSame(1000, $ansicht->positionen[0]->preisSnapshot);
        self::assertSame(1500, $ansicht->positionen[0]->aktuellerPreis);
        self::assertTrue($ansicht->positionen[0]->preisAbweichung);
        self::assertSame(1000, $this->korb()->positionen()[0]->preisSnapshot);
    }

    public function testLegtKeineZeilenInDerDatenbankAn(): void
    {
        $this->korb()->hinzufuegen(WareFactory::createOne()->getId());
        $this->korb()->anzeigen();

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM warenkorb'));
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM warenkorbposition'));
    }

    public function testInhaltUeberstehtMigrate(): void
    {
        $ware = WareFactory::createOne();
        $this->korb()->hinzufuegen($ware->getId());

        $this->session->migrate(true);

        self::assertCount(1, $this->korb()->positionen());
    }

    public function testKaputteEintraegeWerdenIgnoriert(): void
    {
        $ware = WareFactory::createOne();
        $this->korb();
        $id = $ware->getId()->toRfc4122();
        $this->session->set('warenkorb', [
            'kaputt',
            ['wareId' => 'keine-uuid', 'preisSnapshot' => 1, 'hinzugefuegtAm' => '2026-01-01T00:00:00+00:00'],
            ['wareId' => $id, 'preisSnapshot' => 'x', 'hinzugefuegtAm' => '2026-01-01T00:00:00+00:00'],
            ['wareId' => $id, 'preisSnapshot' => 700, 'hinzugefuegtAm' => 'nie'],
            ['wareId' => $id, 'preisSnapshot' => 700, 'hinzugefuegtAm' => '2026-01-01T00:00:00+00:00'],
        ]);

        $positionen = $this->korb()->positionen();

        self::assertCount(1, $positionen);
        self::assertSame(700, $positionen[0]->preisSnapshot);
    }

    public function testEntferneWarenEntferntNurDieGenannten(): void
    {
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $c = WareFactory::createOne();
        foreach ([$a, $b, $c] as $ware) {
            $this->korb()->hinzufuegen($ware->getId());
        }

        $this->korb()->entferneWaren([$a->getId(), $c->getId(), Uuid::v7()]);

        self::assertSame(
            [$b->getId()->toRfc4122()],
            array_map(static fn ($p) => $p->wareId->toRfc4122(), $this->korb()->positionen()),
        );
    }

    /**
     * Der Container-Service nutzt den globalen RequestStack; der Test braucht einen eigenen mit Mock-Session,
     * daher wird er mit den echten Services des Containers selbst zusammengesetzt.
     */
    public function testAnzeigeMarkiertFremdUndEigenGesperrteWare(): void
    {
        $fremd = WareFactory::new()->gesperrt()->create();
        $eigeneBestellung = BestellungFactory::new()->laufend()->create();
        $eigen = WareFactory::new()->gesperrt($eigeneBestellung)->create();
        $frei = WareFactory::createOne();
        $korb = $this->korb();
        foreach ([$fremd, $eigen, $frei] as $ware) {
            $korb->hinzufuegen($ware->getId());
        }
        (new GastBestellungSitzung($this->stack))->merken($eigeneBestellung->getId());

        $positionen = $korb->anzeigen()->positionen;

        self::assertTrue($positionen[0]->gesperrt);
        self::assertFalse($positionen[0]->inEigenerBestellung);
        self::assertFalse($positionen[1]->gesperrt);
        self::assertTrue($positionen[1]->inEigenerBestellung);
        self::assertFalse($positionen[2]->gesperrt);
        self::assertFalse($positionen[2]->inEigenerBestellung);
    }

    private function korb(): SessionWarenkorb
    {
        if (!isset($this->session)) {
            $this->session = new Session(new MockArraySessionStorage());
            $request = new Request();
            $request->setSession($this->session);
            $this->stack = new RequestStack();
            $this->stack->push($request);
        }
        $c = self::getContainer();

        return new SessionWarenkorb(
            $this->stack,
            $c->get(WareRepository::class),
            $c->get(HinzufuegenRegel::class),
            $c->get(ClockInterface::class),
            $c->get(AnsichtBauer::class),
            new GastBestellungSitzung($this->stack),
        );
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
