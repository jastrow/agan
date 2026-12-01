<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Bestellung;

use App\Entity\Bestellung;
use App\Web\Bestellung\BestellLage;
use App\Web\Bestellung\BestellZustand;
use PHPUnit\Framework\TestCase;

final class BestellLageTest extends TestCase
{
    public function testInBestellungVorAblaufIstLaeuft(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable('2026-06-15 10:00:00'));

        $lage = BestellLage::ausBestellung($bestellung, new \DateTimeImmutable('2026-06-15 10:59:59'));

        self::assertSame(BestellZustand::Laeuft, $lage->zustand);
        self::assertSame($bestellung, $lage->bestellung);
    }

    public function testInBestellungNachAblaufIstAbgelaufen(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable('2026-06-15 10:00:00'));

        $lage = BestellLage::ausBestellung($bestellung, new \DateTimeImmutable('2026-06-15 11:00:00'));

        self::assertSame(BestellZustand::Abgelaufen, $lage->zustand);
    }

    public function testBestelltIstAbgeschlossen(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable('2026-06-15 10:00:00'));
        $bestellung->abschliessen(new \DateTimeImmutable('2026-06-15 10:05:00'));

        $lage = BestellLage::ausBestellung($bestellung, new \DateTimeImmutable('2026-06-15 12:00:00'));

        self::assertSame(BestellZustand::Abgeschlossen, $lage->zustand);
    }

    public function testAbgebrochenIstAbgebrochen(): void
    {
        $bestellung = new Bestellung(null, new \DateTimeImmutable('2026-06-15 10:00:00'));
        $bestellung->abbrechen(new \DateTimeImmutable('2026-06-15 10:05:00'));

        $lage = BestellLage::ausBestellung($bestellung, new \DateTimeImmutable('2026-06-15 10:06:00'));

        self::assertSame(BestellZustand::Abgebrochen, $lage->zustand);
    }
}
