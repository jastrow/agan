<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ware;

use App\Entity\Ware;
use App\Tests\Factory\WareFactory;
use App\Ware\Pflege\WareEingabe;
use App\Ware\Pflege\WarePflege;
use App\Ware\WareGesperrt;
use App\Ware\WareVerkauft;
use App\Ware\Zustand;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class WarePflegeSperreTest extends KernelTestCase
{
    use Factories;
    use ClockSensitiveTrait;

    private const string JETZT = '2026-06-15 10:00:00';

    public function testGesperrteWareMitGeaendertemPreisWirftWareGesperrtUndBleibtUnveraendert(): void
    {
        $ware = $this->gesperrteWare(1000, '+30 minutes');

        try {
            $this->pflege()->aendern($ware, $this->request($ware, 2000), $ware->getRevision());
            self::fail('WareGesperrt erwartet.');
        } catch (WareGesperrt) {
            self::assertSame(1000, $ware->getPreis());
            self::assertSame(1, $ware->getRevision());
        }
    }

    public function testGesperrteWareMitGleichemPreisIstAenderbar(): void
    {
        $ware = $this->gesperrteWare(1000, '+30 minutes');

        $this->pflege()->aendern($ware, $this->request($ware, 1000, 'Neue Beschreibung'), $ware->getRevision());

        self::assertSame('Neue Beschreibung', $ware->getBeschreibung());
    }

    public function testGesperrteWareIstNichtLoeschbar(): void
    {
        $ware = $this->gesperrteWare(1000, '+30 minutes');

        $this->expectException(WareGesperrt::class);
        $this->pflege()->loeschen($ware);
    }

    public function testAbgelaufeneSperreErlaubtPreisaenderungUndLoeschen(): void
    {
        $ware = $this->gesperrteWare(1000, '-1 second');

        $this->pflege()->aendern($ware, $this->request($ware, 2000), $ware->getRevision());
        self::assertSame(2000, $ware->getPreis());

        $this->pflege()->loeschen($ware);
        self::assertNotNull($ware->getGeloeschtAm());
    }

    public function testSperreGenauZumLockedUntilIstFrei(): void
    {
        $ware = $this->gesperrteWare(1000, '+0 seconds');

        $this->pflege()->aendern($ware, $this->request($ware, 2000), $ware->getRevision());

        self::assertSame(2000, $ware->getPreis());
    }

    public function testVerkaufteGesperrteWareWirftWareVerkauftVorWareGesperrt(): void
    {
        $ware = WareFactory::new(['preis' => 1000])->verkauft()->create();
        // Das Modell verhindert diesen Zustand; die Prüfreihenfolge wird daher mit erzwungener Sperre belegt.
        $sperre = new \DateTimeImmutable('2026-06-15 11:00:00');
        new \ReflectionProperty(Ware::class, 'lockedUntil')->setValue($ware, $sperre);
        self::mockTime(self::JETZT);

        try {
            $this->pflege()->aendern($ware, $this->request($ware, 2000), $ware->getRevision());
            self::fail('WareVerkauft erwartet.');
        } catch (WareVerkauft) {
        }

        $this->expectException(WareVerkauft::class);
        $this->pflege()->loeschen($ware);
    }

    private function gesperrteWare(int $preis, string $bisRelativ): Ware
    {
        self::mockTime(self::JETZT);
        $bis = new \DateTimeImmutable(self::JETZT . ' ' . $bisRelativ);

        return WareFactory::new(['preis' => $preis])->gesperrt(null, $bis)->create();
    }

    private function request(Ware $ware, int $preis, string $beschreibung = 'Beschreibung'): WareEingabe
    {
        return new WareEingabe(
            versionId: $ware->getVersion()->getId()->toRfc4122(),
            farbeId: $ware->getFarbe()->getId()->toRfc4122(),
            zustand: Zustand::from('gut'),
            preis: $preis,
            beschreibung: $beschreibung,
        );
    }

    private function pflege(): WarePflege
    {
        return self::getContainer()->get(WarePflege::class);
    }
}
