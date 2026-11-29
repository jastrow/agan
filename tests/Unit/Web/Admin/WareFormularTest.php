<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Admin;

use App\Web\Admin\WareFormular;
use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;

final class WareFormularTest extends TestCase
{
    private const string E1 = '0198a000-0000-7000-8000-000000000001';
    private const string E2 = '0198a000-0000-7000-8000-000000000002';
    private const string E3 = '0198a000-0000-7000-8000-000000000003';
    private const string E4 = '0198a000-0000-7000-8000-000000000004';

    public function testZuEingabeUebernimmtFelderUndWerteInReihenfolge(): void
    {
        $formular = new WareFormular();
        $formular->farbeId = '0198a000-0000-7000-8000-0000000000f1';
        $formular->zustand = Zustand::SehrGut;
        $formular->preis = 1999;
        $formular->beschreibung = 'Text';
        $formular->eigenschaftswerte = [self::E1 => 128, self::E2 => '  Schwarz  '];

        $eingabe = $formular->zuEingabe('0198a000-0000-7000-8000-0000000000a1');

        self::assertSame('0198a000-0000-7000-8000-0000000000a1', $eingabe->versionId);
        self::assertSame('0198a000-0000-7000-8000-0000000000f1', $eingabe->farbeId);
        self::assertSame(Zustand::SehrGut, $eingabe->zustand);
        self::assertSame(1999, $eingabe->preis);
        self::assertSame('Text', $eingabe->beschreibung);
        self::assertCount(2, $eingabe->eigenschaftswerte);
        self::assertSame(self::E1, $eingabe->eigenschaftswerte[0]->eigenschaftId);
        self::assertSame(128, $eingabe->eigenschaftswerte[0]->wert);
        self::assertSame(self::E2, $eingabe->eigenschaftswerte[1]->eigenschaftId);
        self::assertSame('Schwarz', $eingabe->eigenschaftswerte[1]->wert);
    }

    public function testZuEingabeUeberspringtLeereWerteAberNichtNull(): void
    {
        $formular = new WareFormular();
        $formular->farbeId = 'f';
        $formular->zustand = Zustand::Neu;
        $formular->preis = 0;
        $formular->beschreibung = 'x';
        $formular->eigenschaftswerte = [self::E1 => null, self::E2 => '', self::E3 => '   ', self::E4 => 0];

        $eingabe = $formular->zuEingabe('v');

        self::assertCount(1, $eingabe->eigenschaftswerte);
        self::assertSame(self::E4, $eingabe->eigenschaftswerte[0]->eigenschaftId);
        self::assertSame(0, $eingabe->eigenschaftswerte[0]->wert);
    }
}
