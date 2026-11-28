<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use App\Bestellung\CustomerBestellung;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Der Warenkorb wird vom Start-Service selbst unter dem Lock gelesen, nie vorab.
 * Echte Parallelität ist unter dama (eine Transaktion/Verbindung) nicht testbar;
 * geprüft wird, dass der Inhalt aus der Datenbank stammt und nicht aus dem EntityManager.
 */
final class CustomerBestellungTest extends KernelTestCase
{
    use BestellungServicesTrait;

    public function testStartLiestPositionenAusDemAktuellenDbStandUndNichtAusDemIdentityMap(): void
    {
        $customer = CustomerFactory::createOne();
        $alt = WareFactory::createOne();
        $neu = WareFactory::createOne();
        $warenkorb = WarenkorbFactory::new()->fuer($customer)->mitWaren($alt)->create();
        // Warenkorb samt Positionen liegt im EntityManager; die Datenbank ändert sich daran vorbei.
        $this->connection()->executeStatement(
            'DELETE FROM warenkorbposition WHERE warenkorb_id = ?',
            [$warenkorb->getId()->toRfc4122()],
        );
        $this->connection()->executeStatement(
            'INSERT INTO warenkorbposition (id, warenkorb_id, ware_id, preis_snapshot, hinzugefuegt_am) '
            . 'VALUES (?, ?, ?, ?, ?)',
            [
                Uuid::v7()->toRfc4122(),
                $warenkorb->getId()->toRfc4122(),
                $neu->getId()->toRfc4122(),
                4242,
                '2026-06-15 10:00:00',
            ],
        );

        $bestellung = $this->dienst()->starten($customer);

        self::assertCount(1, $bestellung->getPositionen());
        $position = $bestellung->getPositionen()->first();
        self::assertNotFalse($position);
        self::assertSame($neu->getId()->toRfc4122(), $position->getWare()->getId()->toRfc4122());
        self::assertSame(4242, $position->getWarenkorbPreis());
        self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($neu)['locked_by']);
        self::assertNull($this->wareZeile($alt)['locked_by']);
    }

    public function testLeererDbWarenkorbWirdTrotzVollemIdentityMapAbgelehnt(): void
    {
        $customer = CustomerFactory::createOne();
        $warenkorb = WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();
        $this->connection()->executeStatement(
            'DELETE FROM warenkorbposition WHERE warenkorb_id = ?',
            [$warenkorb->getId()->toRfc4122()],
        );

        $this->expectException(WarenkorbLeer::class);
        $this->dienst()->starten($customer);
    }

    private function dienst(): CustomerBestellung
    {
        return self::getContainer()->get(CustomerBestellung::class);
    }
}
