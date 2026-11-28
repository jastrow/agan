<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use App\Bestellung\Bestellstatus;
use App\Bestellung\Exception\BestellungAbgebrochen;
use App\Bestellung\Exception\BestellungAbgelaufen;
use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Bestellung\Kaeufer;
use App\Bestellung\Sperrgrund;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class BestellungAbschliessenTest extends KernelTestCase
{
    use BestellungServicesTrait;
    use ClockSensitiveTrait;

    private const string JETZT = '2026-06-15 10:00:00';

    protected function setUp(): void
    {
        self::mockTime(self::JETZT);
    }

    public function testAbschlussVerkauftWarenUndEntferntSperren(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne(['preis' => 1500]);
        $b = WareFactory::createOne(['preis' => 2500]);
        $bestellung = $this->starten(Kaeufer::customer($customer), $a, $b);
        self::mockTime('2026-06-15 10:20:00');

        $ergebnis = $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());

        self::assertSame($bestellung, $ergebnis);
        self::assertSame(
            ['status' => 'bestellt', 'abgeschlossen_am' => '2026-06-15 10:20:00', 'summe' => 4000],
            $this->bestellungZeile($bestellung),
        );
        foreach ([$a, $b] as $ware) {
            $zeile = $this->wareZeile($ware);
            self::assertTrue($zeile['verkauft']);
            self::assertSame('2026-06-15 10:20:00', $zeile['verkauft_am']);
            self::assertSame($bestellung->getId()->toRfc4122(), $zeile['bestellung_id']);
            self::assertNull($zeile['locked_by']);
            self::assertNull($zeile['locked_until']);
        }
    }

    public function testGastKannMitSessionIdAbschliessen(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::gast(null), $ware);

        $this->abschliesser()->abschliessen(Kaeufer::gast($bestellung->getId()), $bestellung->getId());

        self::assertSame(Bestellstatus::Bestellt, $bestellung->getStatus());
        self::assertTrue($this->wareZeile($ware)['verkauft']);
    }

    public function testEntferntNurBestellteWarenAusDemDbWarenkorb(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $uebrig = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($a, $b, $uebrig)->create();
        $bestellung = $this->starten(Kaeufer::customer($customer), $a, $b);

        $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());

        $ids = $this->connection()->fetchFirstColumn(
            'SELECT p.ware_id FROM warenkorbposition p JOIN warenkorb k ON k.id = p.warenkorb_id '
            . 'WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
        self::assertSame([$uebrig->getId()->toRfc4122()], $ids);
    }

    public function testNachSechzigMinutenAbgelehntUndNichtsVerkauft(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), $ware);
        // Grenze: laeuftAbAm selbst gilt bereits als abgelaufen.
        self::mockTime('2026-06-15 11:00:00');

        try {
            $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());
            self::fail('BestellungAbgelaufen erwartet.');
        } catch (BestellungAbgelaufen) {
            self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
            self::assertFalse($this->wareZeile($ware)['verkauft']);
            self::assertTrue($this->em()->isOpen());
        }
    }

    public function testEineSekundeVorAblaufIstAbschlussMoeglich(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::gast(null), $ware);
        self::mockTime('2026-06-15 10:59:59');

        $this->abschliesser()->abschliessen(Kaeufer::gast($bestellung->getId()), $bestellung->getId());

        self::assertTrue($this->wareZeile($ware)['verkauft']);
    }

    public function testNachAblaufKannEinAndererKaeuferDieWareSperren(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::gast(null), $ware);
        self::mockTime('2026-06-15 11:00:00');
        try {
            $this->abschliesser()->abschliessen(Kaeufer::gast($bestellung->getId()), $bestellung->getId());
        } catch (BestellungAbgelaufen) {
        }

        $neue = $this->starten(Kaeufer::gast(null), $ware);

        self::assertSame($neue->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
    }

    public function testAbgebrocheneBestellungWirdAbgelehnt(): void
    {
        $customer = CustomerFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), WareFactory::createOne());
        $this->abbrecher()->abbrechen(Kaeufer::customer($customer), $bestellung->getId());

        $this->expectException(BestellungAbgebrochen::class);
        $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());
    }

    public function testBereitsAbgeschlosseneBestellungWirdAbgelehnt(): void
    {
        $customer = CustomerFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), WareFactory::createOne());
        $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());

        $this->expectException(BestellungBereitsAbgeschlossen::class);
        $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());
    }

    public function testFremderCustomerBekommtNichtGefunden(): void
    {
        $customer = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), $ware);

        try {
            $this->abschliesser()->abschliessen(Kaeufer::customer($fremder), $bestellung->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (BestellungNichtGefunden) {
            self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
            self::assertFalse($this->wareZeile($ware)['verkauft']);
        }
    }

    public function testCustomerKannGastbestellungNichtAbschliessen(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::gast(null), $ware);

        try {
            $this->abschliesser()->abschliessen(Kaeufer::customer(CustomerFactory::createOne()), $bestellung->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (BestellungNichtGefunden) {
            self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
            self::assertFalse($this->wareZeile($ware)['verkauft']);
            self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
        }
    }

    public function testUnbekannteBestellungBekommtNichtGefunden(): void
    {
        $this->expectException(BestellungNichtGefunden::class);
        $this->abschliesser()->abschliessen(Kaeufer::customer(CustomerFactory::createOne()), Uuid::v7());
    }

    public function testGeloeschteWareVerhindertAbschlussOhneAenderung(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), $a, $b);
        $b->loeschen(new \DateTimeImmutable(self::JETZT));
        $this->em()->flush();

        try {
            $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (WarenNichtBestellbar $e) {
            self::assertCount(1, $e->getWaren());
            self::assertTrue($e->getWaren()[0]['wareId']->equals($b->getId()));
            self::assertSame(Sperrgrund::Geloescht, $e->getWaren()[0]['grund']);
            self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
            self::assertFalse($this->wareZeile($a)['verkauft']);
            self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($a)['locked_by']);
            self::assertTrue($this->em()->isOpen());
        }
    }

    public function testWareDieNichtMehrVonDieserBestellungGesperrtIstVerhindertAbschluss(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::gast(null), $ware);
        $fremd = $this->starten(Kaeufer::gast(null), WareFactory::createOne());
        $ware->sperren($fremd, $fremd->getLaeuftAbAm());
        $this->em()->flush();

        try {
            $this->abschliesser()->abschliessen(Kaeufer::gast($bestellung->getId()), $bestellung->getId());
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (WarenNichtBestellbar $e) {
            self::assertSame(Sperrgrund::Gesperrt, $e->getWaren()[0]['grund']);
            self::assertFalse($this->wareZeile($ware)['verkauft']);
        }
    }
}
