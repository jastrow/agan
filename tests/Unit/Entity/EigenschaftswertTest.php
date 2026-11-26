<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Eigenschaft;
use App\Entity\Eigenschaftswert;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Ware;
use App\Entity\Warentyp;
use App\Ware\EigenschaftDatentyp;
use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;

final class EigenschaftswertTest extends TestCase
{
    public function testGanzzahlLandetInWertGanzzahl(): void
    {
        $wert = $this->wertFuer(EigenschaftDatentyp::Ganzzahl, 256);

        self::assertSame(256, $wert->getWertGanzzahl());
        self::assertNull($wert->getWertText());
        self::assertSame(256, $wert->getWert());
    }

    public function testTextLandetInWertText(): void
    {
        $wert = $this->wertFuer(EigenschaftDatentyp::Text, 'Obsidian');

        self::assertSame('Obsidian', $wert->getWertText());
        self::assertNull($wert->getWertGanzzahl());
        self::assertSame('Obsidian', $wert->getWert());
    }

    private function wertFuer(EigenschaftDatentyp $datentyp, int|string $wert): Eigenschaftswert
    {
        $warentyp = new Warentyp('Smartphone');
        $eigenschaft = new Eigenschaft($warentyp, 'Merkmal', $datentyp);
        $version = new Version(new Modell(new Hersteller('Apple'), $warentyp, 'iPhone'), '13');
        $jetzt = new \DateTimeImmutable('2026-03-01');
        $ware = new Ware($version, new Farbe('Schwarz'), Zustand::Gut, 100, 'Text', $jetzt);
        $ware->setzeEigenschaftswert($eigenschaft, $wert, new \DateTimeImmutable('2026-03-01'));

        return $ware->getEigenschaftswerte()->first() ?: throw new \LogicException('Kein Wert');
    }
}
