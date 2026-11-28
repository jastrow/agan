<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Kaeufer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class BestellungAbbrechenTest extends KernelTestCase
{
    use BestellungServicesTrait;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testAbbrechenSetztStatusUndGibtSperrenFrei(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), $a, $b);
        self::mockTime('2026-06-15 10:10:00');

        $this->abbrecher()->abbrechen(Kaeufer::customer($customer), $bestellung->getId());

        self::assertSame('abgebrochen', $this->bestellungZeile($bestellung)['status']);
        foreach ([$a, $b] as $ware) {
            self::assertNull($this->wareZeile($ware)['locked_by']);
            self::assertNull($this->wareZeile($ware)['locked_until']);
            self::assertFalse($this->wareZeile($ware)['verkauft']);
        }
    }

    public function testAbgeschlosseneBestellungKannNichtAbgebrochenWerden(): void
    {
        $customer = CustomerFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), WareFactory::createOne());
        $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());

        $this->expectException(BestellungBereitsAbgeschlossen::class);
        $this->abbrecher()->abbrechen(Kaeufer::customer($customer), $bestellung->getId());
    }

    public function testBereitsAbgebrocheneBestellungIstIdempotent(): void
    {
        $customer = CustomerFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), WareFactory::createOne());
        $this->abbrecher()->abbrechen(Kaeufer::customer($customer), $bestellung->getId());

        $this->abbrecher()->abbrechen(Kaeufer::customer($customer), $bestellung->getId());

        self::assertSame('abgebrochen', $this->bestellungZeile($bestellung)['status']);
    }

    public function testAbgelaufeneLaufendeBestellungIstAbbrechbar(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::gast(null), $ware);
        self::mockTime('2026-06-15 12:00:00');

        $this->abbrecher()->abbrechen(Kaeufer::gast($bestellung->getId()), $bestellung->getId());

        self::assertSame('abgebrochen', $this->bestellungZeile($bestellung)['status']);
        self::assertNull($this->wareZeile($ware)['locked_by']);
    }

    public function testNachAblaufFremdNeuGesperrteWareBleibtUnberuehrt(): void
    {
        $ware = WareFactory::createOne();
        $alte = $this->starten(Kaeufer::gast(null), $ware);
        self::mockTime('2026-06-15 11:30:00');
        $neue = $this->starten(Kaeufer::gast(null), $ware);

        $this->abbrecher()->abbrechen(Kaeufer::gast($alte->getId()), $alte->getId());

        self::assertSame('abgebrochen', $this->bestellungZeile($alte)['status']);
        self::assertSame($neue->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
        self::assertSame('2026-06-15 12:30:00', $this->wareZeile($ware)['locked_until']);
    }

    public function testFremdeBestellungBekommtNichtGefunden(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), $ware);

        try {
            $this->abbrecher()->abbrechen(Kaeufer::customer(CustomerFactory::createOne()), $bestellung->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (BestellungNichtGefunden) {
            self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
            self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
        }
    }

    public function testCustomerKannGastbestellungNichtAbbrechen(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::gast(null), $ware);

        try {
            $this->abbrecher()->abbrechen(Kaeufer::customer(CustomerFactory::createOne()), $bestellung->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (BestellungNichtGefunden) {
            self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
            self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
        }
    }

    public function testUnbekannteBestellungBekommtNichtGefunden(): void
    {
        $this->expectException(BestellungNichtGefunden::class);
        $this->abbrecher()->abbrechen(Kaeufer::gast(null), Uuid::v7());
    }
}
