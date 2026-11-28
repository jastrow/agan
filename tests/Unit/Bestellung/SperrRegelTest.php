<?php

declare(strict_types=1);

namespace App\Tests\Unit\Bestellung;

use App\Bestellung\SperrRegel;
use App\Bestellung\Sperrgrund;
use App\Entity\Bestellung;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Ware;
use App\Entity\Warentyp;
use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;

final class SperrRegelTest extends TestCase
{
    private const string JETZT = '2026-06-15 10:00:00';

    public function testFreieWareIstSperrbar(): void
    {
        self::assertNull($this->regel()->bewerte($this->ware(), $this->jetzt(), null));
    }

    public function testUnbekannteWareHatGrundUnbekannt(): void
    {
        self::assertSame(Sperrgrund::Unbekannt, $this->regel()->bewerte(null, $this->jetzt(), null));
    }

    public function testGeloeschteWareHatGrundGeloescht(): void
    {
        $ware = $this->ware();
        $ware->loeschen($this->jetzt());

        self::assertSame(Sperrgrund::Geloescht, $this->regel()->bewerte($ware, $this->jetzt(), null));
    }

    public function testVerkaufteWareHatGrundVerkauft(): void
    {
        $ware = $this->ware();
        $ware->verkaufen(new Bestellung(null, $this->jetzt()), $this->jetzt());

        self::assertSame(Sperrgrund::Verkauft, $this->regel()->bewerte($ware, $this->jetzt(), null));
    }

    public function testFremdAktivGesperrteWareHatGrundGesperrt(): void
    {
        $ware = $this->ware();
        $ware->sperren(new Bestellung(null, $this->jetzt()), $this->jetzt()->modify('+1 second'));

        self::assertSame(Sperrgrund::Gesperrt, $this->regel()->bewerte($ware, $this->jetzt(), null));
    }

    public function testSperreDerEigenenAltenBestellungZaehltAlsFrei(): void
    {
        $alte = new Bestellung(null, $this->jetzt());
        $ware = $this->ware();
        $ware->sperren($alte, $this->jetzt()->modify('+10 minutes'));

        self::assertNull($this->regel()->bewerte($ware, $this->jetzt(), $alte));
    }

    public function testSperreEinerAnderenBestellungBleibtAuchMitEigenerAlterBestellungBelegt(): void
    {
        $ware = $this->ware();
        $ware->sperren(new Bestellung(null, $this->jetzt()), $this->jetzt()->modify('+10 minutes'));

        self::assertSame(
            Sperrgrund::Gesperrt,
            $this->regel()->bewerte($ware, $this->jetzt(), new Bestellung(null, $this->jetzt())),
        );
    }

    public function testAbgelaufeneFremdeSperreIstFrei(): void
    {
        $ware = $this->ware();
        $ware->sperren(new Bestellung(null, $this->jetzt()), $this->jetzt()->modify('-1 second'));

        self::assertNull($this->regel()->bewerte($ware, $this->jetzt(), null));
    }

    public function testSperreMitAblaufGenauJetztIstFrei(): void
    {
        $ware = $this->ware();
        $ware->sperren(new Bestellung(null, $this->jetzt()), $this->jetzt());

        self::assertNull($this->regel()->bewerte($ware, $this->jetzt(), null));
    }

    private function regel(): SperrRegel
    {
        return new SperrRegel();
    }

    private function jetzt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::JETZT);
    }

    private function ware(): Ware
    {
        return new Ware(
            new Version(new Modell(new Hersteller('Apple'), new Warentyp('Smartphone'), 'iPhone'), '13'),
            new Farbe('Schwarz'),
            Zustand::Gut,
            1000,
            'Beschreibung',
            $this->jetzt(),
        );
    }
}
