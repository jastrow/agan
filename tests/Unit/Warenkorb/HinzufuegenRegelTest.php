<?php

declare(strict_types=1);

namespace App\Tests\Unit\Warenkorb;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Ware;
use App\Entity\Warentyp;
use App\Ware\Zustand;
use App\Warenkorb\Ablehnungsgrund;
use App\Warenkorb\Entscheidung;
use App\Warenkorb\Exception\WareNichtGefunden;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Warenkorb\HinzufuegenRegel;
use App\Ware\WareVerkauft;
use PHPUnit\Framework\TestCase;

final class HinzufuegenRegelTest extends TestCase
{
    public function testNeueVerfuegbareWareWirdHinzugefuegt(): void
    {
        self::assertSame(Entscheidung::Hinzufuegen, (new HinzufuegenRegel())->bewerte($this->ware(), false, 0));
    }

    public function testBereitsEnthalteneWareIstBereitsVorhandenAuchWennVerkauftGeloeschtOderVoll(): void
    {
        $regel = new HinzufuegenRegel();
        $verkauft = $this->ware();
        $verkauft->verkaufen($this->kaeufer(), new \DateTimeImmutable('2026-01-02'));
        $geloescht = $this->ware();
        $geloescht->loeschen(new \DateTimeImmutable('2026-01-02'));

        self::assertSame(Entscheidung::BereitsVorhanden, $regel->bewerte($this->ware(), true, 0));
        self::assertSame(Entscheidung::BereitsVorhanden, $regel->bewerte($verkauft, true, 1));
        self::assertSame(Entscheidung::BereitsVorhanden, $regel->bewerte($geloescht, true, 1));
        self::assertSame(Entscheidung::BereitsVorhanden, $regel->bewerte(null, true, 1));
        self::assertSame(Entscheidung::BereitsVorhanden, $regel->bewerte($this->ware(), true, 50));
    }

    public function testUnbekannteWareIstNichtGefunden(): void
    {
        self::assertSame(Entscheidung::NichtGefunden, (new HinzufuegenRegel())->bewerte(null, false, 0));
    }

    public function testGeloeschteWareIstNichtGefunden(): void
    {
        $ware = $this->ware();
        $ware->loeschen(new \DateTimeImmutable('2026-01-02'));

        self::assertSame(Entscheidung::NichtGefunden, (new HinzufuegenRegel())->bewerte($ware, false, 0));
    }

    public function testVerkaufteWareIstVerkauft(): void
    {
        $ware = $this->ware();
        $ware->verkaufen($this->kaeufer(), new \DateTimeImmutable('2026-01-02'));

        self::assertSame(Entscheidung::Verkauft, (new HinzufuegenRegel())->bewerte($ware, false, 0));
    }

    public function testGesperrteWareWirdHinzugefuegt(): void
    {
        $ware = $this->ware();
        $ware->sperren();

        self::assertSame(Entscheidung::Hinzufuegen, (new HinzufuegenRegel())->bewerte($ware, false, 0));
    }

    public function testFuenfzigstePositionIstErlaubtEinundfuenfzigsteNicht(): void
    {
        $regel = new HinzufuegenRegel();

        self::assertSame(Entscheidung::Hinzufuegen, $regel->bewerte($this->ware(), false, 49));
        self::assertSame(Entscheidung::Limit, $regel->bewerte($this->ware(), false, 50));
    }

    public function testAblehnungsgruende(): void
    {
        self::assertNull(Entscheidung::Hinzufuegen->alsAblehnungsgrund());
        self::assertNull(Entscheidung::BereitsVorhanden->alsAblehnungsgrund());
        self::assertSame(Ablehnungsgrund::NichtGefunden, Entscheidung::NichtGefunden->alsAblehnungsgrund());
        self::assertSame(Ablehnungsgrund::Verkauft, Entscheidung::Verkauft->alsAblehnungsgrund());
        self::assertSame(Ablehnungsgrund::Limit, Entscheidung::Limit->alsAblehnungsgrund());
        self::assertSame('nicht_gefunden', Ablehnungsgrund::NichtGefunden->value);
        self::assertSame('verkauft', Ablehnungsgrund::Verkauft->value);
        self::assertSame('limit', Ablehnungsgrund::Limit->value);
    }

    public function testWirfFallsAbgelehnt(): void
    {
        Entscheidung::Hinzufuegen->wirfFallsAbgelehnt();
        Entscheidung::BereitsVorhanden->wirfFallsAbgelehnt();

        foreach (
            [
            [Entscheidung::NichtGefunden, WareNichtGefunden::class],
            [Entscheidung::Verkauft, WareVerkauft::class],
            [Entscheidung::Limit, WarenkorbVoll::class],
            ] as [$entscheidung, $exception]
        ) {
            try {
                $entscheidung->wirfFallsAbgelehnt();
                self::fail('Exception erwartet: ' . $exception);
            } catch (\Throwable $e) {
                self::assertInstanceOf($exception, $e);
            }
        }
    }

    private function ware(): Ware
    {
        return new Ware(
            new Version(new Modell(new Hersteller('Apple'), new Warentyp('Smartphone'), 'iPhone'), '13'),
            new Farbe('Schwarz'),
            Zustand::Gut,
            1000,
            'Beschreibung',
            new \DateTimeImmutable('2026-01-01'),
        );
    }

    private function kaeufer(): Customer
    {
        return new Customer(
            'a@example.com',
            'hash',
            Salutation::from('herr'),
            'A',
            'B',
            new \DateTimeImmutable('1990-01-01'),
        );
    }
}
