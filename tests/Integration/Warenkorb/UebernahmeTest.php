<?php

declare(strict_types=1);

namespace App\Tests\Integration\Warenkorb;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use App\Warenkorb\Ablehnungsgrund;
use App\Warenkorb\CustomerWarenkorb;
use App\Warenkorb\UebernahmeInterface;
use App\Warenkorb\UebernahmePosition;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class UebernahmeTest extends KernelTestCase
{
    public function testSessionSnapshotUndZeitpunktWerdenUebernommenUndAnzeigeZeigtAbweichung(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne(['preis' => 1500]);
        $am = new \DateTimeImmutable('2026-03-01 12:00:00');

        $ergebnis = $this->uebernahme()->uebernehmen($customer, [new UebernahmePosition($ware->getId(), 1000, $am)]);

        self::assertEquals([$ware->getId()], $ergebnis->uebernommen);
        self::assertFalse($ergebnis->hatAblehnungen());
        $zeile = $this->connection()->fetchAssociative(
            'SELECT p.preis_snapshot, p.hinzugefuegt_am FROM warenkorbposition p '
            . 'JOIN warenkorb k ON k.id = p.warenkorb_id WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
        self::assertIsArray($zeile);
        self::assertSame(1000, $zeile['preis_snapshot']);
        self::assertSame('2026-03-01 12:00:00', $zeile['hinzugefuegt_am']);

        $this->em()->clear();
        $ansicht = self::getContainer()->get(CustomerWarenkorb::class)->anzeigen($customer);
        self::assertSame(1000, $ansicht->positionen[0]->preisSnapshot);
        self::assertSame(1500, $ansicht->positionen[0]->aktuellerPreis);
        self::assertTrue($ansicht->positionen[0]->preisAbweichung);
    }

    public function testVorhandeneWareBleibtUnveraendertUndZaehltAlsUebernommen(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne(['preis' => 1500]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren($ware)->mitSnapshot(1200)->create();

        $ergebnis = $this->uebernahme()->uebernehmen($customer, [
            new UebernahmePosition($ware->getId(), 900, new \DateTimeImmutable('2026-03-01')),
        ]);

        self::assertEquals([$ware->getId()], $ergebnis->uebernommen);
        self::assertSame(1, $this->anzahlPositionen($customer));
        self::assertSame(
            1200,
            $this->connection()->fetchOne('SELECT preis_snapshot FROM warenkorbposition'),
        );
    }

    public function testUnbekannteUndGeloeschteWareWerdenAlsNichtGefundenAbgelehnt(): void
    {
        $customer = CustomerFactory::createOne();
        $geloescht = WareFactory::new()->geloescht()->create();
        $unbekannt = Uuid::v7();

        $ergebnis = $this->uebernahme()->uebernehmen($customer, [
            $this->position($geloescht->getId()),
            $this->position($unbekannt),
        ]);

        self::assertSame([], $ergebnis->uebernommen);
        self::assertCount(2, $ergebnis->abgelehnt);
        foreach ($ergebnis->abgelehnt as $ablehnung) {
            self::assertSame(Ablehnungsgrund::NichtGefunden, $ablehnung->grund);
        }
        self::assertSame(0, $this->anzahlPositionen($customer));
    }

    public function testVerkaufteWareWirdAlsVerkauftAbgelehnt(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::new()->verkauftAn(CustomerFactory::createOne())->create();

        $ergebnis = $this->uebernahme()->uebernehmen($customer, [$this->position($ware->getId())]);

        self::assertCount(1, $ergebnis->abgelehnt);
        self::assertSame(Ablehnungsgrund::Verkauft, $ergebnis->abgelehnt[0]->grund);
        self::assertTrue($ergebnis->abgelehnt[0]->wareId->equals($ware->getId()));
    }

    public function testGesperrteWareWirdUebernommen(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::new()->gesperrt()->create();

        $ergebnis = $this->uebernahme()->uebernehmen($customer, [$this->position($ware->getId())]);

        self::assertCount(1, $ergebnis->uebernommen);
        self::assertSame(1, $this->anzahlPositionen($customer));
    }

    public function testLimitUebernimmtInSessionReihenfolgeBis50UndLehntRestAb(): void
    {
        $customer = CustomerFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(...WareFactory::createMany(48))->create();
        $neu = WareFactory::createMany(4);

        $ergebnis = $this->uebernahme()->uebernehmen(
            $customer,
            array_map(fn ($w): UebernahmePosition => $this->position($w->getId()), $neu),
        );

        self::assertEquals([$neu[0]->getId(), $neu[1]->getId()], $ergebnis->uebernommen);
        self::assertCount(2, $ergebnis->abgelehnt);
        self::assertSame(Ablehnungsgrund::Limit, $ergebnis->abgelehnt[0]->grund);
        self::assertTrue($ergebnis->abgelehnt[0]->wareId->equals($neu[2]->getId()));
        self::assertTrue($ergebnis->abgelehnt[1]->wareId->equals($neu[3]->getId()));
        self::assertSame(50, $this->anzahlPositionen($customer));
    }

    public function testDoppelteEintraegeErzeugenKeinDuplikat(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();

        $ergebnis = $this->uebernahme()->uebernehmen($customer, [
            $this->position($ware->getId()),
            $this->position($ware->getId()),
        ]);

        self::assertCount(1, $ergebnis->uebernommen);
        self::assertSame([], $ergebnis->abgelehnt);
        self::assertSame(1, $this->anzahlPositionen($customer));
    }

    public function testLeereListeLegtKeinenWarenkorbAn(): void
    {
        $ergebnis = $this->uebernahme()->uebernehmen(CustomerFactory::createOne(), []);

        self::assertSame([], $ergebnis->uebernommen);
        self::assertFalse($ergebnis->hatAblehnungen());
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM warenkorb'));
    }

    private function position(Uuid $wareId): UebernahmePosition
    {
        return new UebernahmePosition($wareId, 1000, new \DateTimeImmutable('2026-03-01 12:00:00'));
    }

    private function uebernahme(): UebernahmeInterface
    {
        return self::getContainer()->get(UebernahmeInterface::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function anzahlPositionen(Customer $customer): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM warenkorbposition p JOIN warenkorb k ON k.id = p.warenkorb_id '
            . 'WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
    }
}
