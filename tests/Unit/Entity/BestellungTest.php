<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Bestellung\Bestellstatus;
use App\Entity\Bestellung;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Ware;
use App\Entity\Warentyp;
use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;

final class BestellungTest extends TestCase
{
    private const string T0 = '2026-03-01 12:00:00';

    public function testNeueBestellungLaeuftSechzigMinutenUndStartetOhnePositionen(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));

        self::assertSame(Bestellstatus::InBestellung, $bestellung->getStatus());
        self::assertNull($bestellung->getCustomer());
        self::assertSame(0, $bestellung->getSumme());
        self::assertEquals(new \DateTimeImmutable(self::T0), $bestellung->getErstelltAm());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 13:00:00'), $bestellung->getLaeuftAbAm());
        self::assertNull($bestellung->getAbgeschlossenAm());
    }

    public function testZeitpunkteWerdenAufSekundenGekuerzt(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable('2026-03-01 12:00:00.987654'));

        self::assertSame('000000', $bestellung->getErstelltAm()->format('u'));
        self::assertSame('000000', $bestellung->getLaeuftAbAm()->format('u'));
    }

    public function testSummeBestehtAusBestellpreisenNichtAusWarenkorbPreisen(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));

        $bestellung->positionHinzufuegen($this->ware(), 1200, 1000);
        $bestellung->positionHinzufuegen($this->ware(), 500, 500);

        self::assertSame(1700, $bestellung->getSumme());
        self::assertCount(2, $bestellung->getPositionen());
    }

    public function testDieselbeWareKannNichtZweimalHinzugefuegtWerden(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));
        $ware = $this->ware();
        $bestellung->positionHinzufuegen($ware, 100, 100);

        $this->expectException(\LogicException::class);
        $bestellung->positionHinzufuegen($ware, 100, 100);
    }

    public function testMehrAlsMaximalePositionenWerdenAbgelehnt(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));
        for ($i = 0; $i < Bestellung::MAX_POSITIONEN; ++$i) {
            $bestellung->positionHinzufuegen($this->ware(), 1, 1);
        }

        $this->expectException(\LogicException::class);
        $bestellung->positionHinzufuegen($this->ware(), 1, 1);
    }

    public function testIstAbgelaufenAbLaeuftAbAmInklusiveGrenze(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));

        self::assertFalse($bestellung->isAbgelaufen(new \DateTimeImmutable('2026-03-01 12:59:59')));
        self::assertTrue($bestellung->isAbgelaufen(new \DateTimeImmutable('2026-03-01 13:00:00')));
        self::assertTrue($bestellung->isAbgelaufen(new \DateTimeImmutable('2026-03-01 13:00:01')));
    }

    public function testAbbrechenGibtNurEigeneSperrenFrei(): void
    {
        $jetzt = new \DateTimeImmutable(self::T0);
        $bis = $jetzt->modify('+60 minutes');
        $bestellung = new Bestellung(null, $jetzt);
        $andere = new Bestellung(null, $jetzt);
        $eigene = $this->ware();
        $fremde = $this->ware();
        $bestellung->positionHinzufuegen($eigene, 100, 100);
        $bestellung->positionHinzufuegen($fremde, 100, 100);
        $eigene->sperren($bestellung, $bis);
        $fremde->sperren($andere, $bis);

        $bestellung->abbrechen($jetzt->modify('+5 minutes'));

        self::assertSame(Bestellstatus::Abgebrochen, $bestellung->getStatus());
        self::assertNull($eigene->getLockedBy());
        self::assertNull($eigene->getLockedUntil());
        self::assertSame($andere, $fremde->getLockedBy());
        self::assertEquals($bis, $fremde->getLockedUntil());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 12:05:00'), $bestellung->getAbgeschlossenAm());
    }

    public function testAbschliessenSetztStatusBestelltUndAbgeschlossenAm(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));

        $bestellung->abschliessen(new \DateTimeImmutable('2026-03-01 12:10:00'));

        self::assertSame(Bestellstatus::Bestellt, $bestellung->getStatus());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 12:10:00'), $bestellung->getAbgeschlossenAm());
    }

    public function testAbschliessenNurAusInBestellung(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));
        $bestellung->abbrechen(new \DateTimeImmutable(self::T0));

        $this->expectException(\LogicException::class);
        $bestellung->abschliessen(new \DateTimeImmutable(self::T0));
    }

    public function testAbschliessenZweimalWirft(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable(self::T0));
        $bestellung->abschliessen(new \DateTimeImmutable(self::T0));

        $this->expectException(\LogicException::class);
        $bestellung->abschliessen(new \DateTimeImmutable(self::T0));
    }

    private function ware(): Ware
    {
        return new Ware(
            new Version(new Modell(new Hersteller('Apple'), new Warentyp('Smartphone'), 'iPhone'), '13'),
            new Farbe('Schwarz'),
            Zustand::Gut,
            1000,
            'Beschreibung',
            new \DateTimeImmutable(self::T0),
        );
    }
}
