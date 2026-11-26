<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Eigenschaft;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Loeschbar;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Warentyp;
use App\Ware\EigenschaftDatentyp;
use App\Ware\GeloeschtesStammdatum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StammdatenTest extends TestCase
{
    private const string JETZT = '2026-03-01 12:00:00';

    public function testModellKenntHerstellerUndWarentyp(): void
    {
        $hersteller = new Hersteller('Apple');
        $warentyp = new Warentyp('Smartphone');

        $modell = new Modell($hersteller, $warentyp, 'iPhone 15');

        self::assertSame($hersteller, $modell->getHersteller());
        self::assertSame($warentyp, $modell->getWarentyp());
        self::assertSame('iPhone 15', $modell->getName());
        self::assertSame($modell, (new Version($modell, '128 GB'))->getModell());
    }

    /**
     * @return iterable<string, array{Loeschbar&object}>
     */
    public static function stammdaten(): iterable
    {
        $hersteller = new Hersteller('Apple');
        $warentyp = new Warentyp('Smartphone');
        $modell = new Modell($hersteller, $warentyp, 'iPhone 15');

        yield 'Warentyp' => [new Warentyp('Laptop')];
        yield 'Hersteller' => [new Hersteller('Dell')];
        yield 'Modell' => [new Modell($hersteller, $warentyp, 'iPhone 16')];
        yield 'Version' => [new Version($modell, '256 GB')];
        yield 'Farbe' => [new Farbe('Schwarz')];
        yield 'Eigenschaft' => [new Eigenschaft($warentyp, 'Speicher', EigenschaftDatentyp::Ganzzahl, 'GB', true)];
    }

    #[DataProvider('stammdaten')]
    public function testUmbenennenAendertNamen(object $stammdatum): void
    {
        \assert(method_exists($stammdatum, 'umbenennen') && method_exists($stammdatum, 'getName'));

        $stammdatum->umbenennen('  Neuer Name ');

        self::assertSame('Neuer Name', $stammdatum->getName());
    }

    #[DataProvider('stammdaten')]
    public function testLoeschenSetztGeloeschtAm(Loeschbar $stammdatum): void
    {
        $jetzt = new \DateTimeImmutable(self::JETZT);
        self::assertFalse($stammdatum->isGeloescht());
        self::assertNull($stammdatum->getGeloeschtAm());

        \assert(method_exists($stammdatum, 'loeschen'));
        $stammdatum->loeschen($jetzt);

        self::assertTrue($stammdatum->isGeloescht());
        self::assertEquals($jetzt, $stammdatum->getGeloeschtAm());
    }

    public function testNameWirdGetrimmt(): void
    {
        $warentyp = new Warentyp('  Laptop ');

        self::assertSame('Laptop', $warentyp->getName());
        self::assertSame('Dell', (new Hersteller("\tDell\n"))->getName());
        self::assertSame('Rot', (new Farbe(' Rot '))->getName());
        self::assertSame('RAM', (new Eigenschaft($warentyp, ' RAM ', EigenschaftDatentyp::Text))->getName());
    }

    /**
     * @return iterable<string, array{\Closure(\DateTimeImmutable): object}>
     */
    public static function geloeschteReferenzen(): iterable
    {
        $jetzt = new \DateTimeImmutable(self::JETZT);

        yield 'Modell mit gelöschtem Hersteller' => [static function () use ($jetzt): object {
            $hersteller = new Hersteller('Apple');
            $hersteller->loeschen($jetzt);

            return new Modell($hersteller, new Warentyp('Smartphone'), 'iPhone');
        }];
        yield 'Modell mit gelöschtem Warentyp' => [static function () use ($jetzt): object {
            $warentyp = new Warentyp('Smartphone');
            $warentyp->loeschen($jetzt);

            return new Modell(new Hersteller('Apple'), $warentyp, 'iPhone');
        }];
        yield 'Version mit gelöschtem Modell' => [static function () use ($jetzt): object {
            $modell = new Modell(new Hersteller('Apple'), new Warentyp('Smartphone'), 'iPhone');
            $modell->loeschen($jetzt);

            return new Version($modell, '128 GB');
        }];
        yield 'Eigenschaft mit gelöschtem Warentyp' => [static function () use ($jetzt): object {
            $warentyp = new Warentyp('Smartphone');
            $warentyp->loeschen($jetzt);

            return new Eigenschaft($warentyp, 'Speicher', EigenschaftDatentyp::Ganzzahl);
        }];
    }

    /**
     * @param \Closure(\DateTimeImmutable): object $erzeuge
     */
    #[DataProvider('geloeschteReferenzen')]
    public function testNeuesModellMitGeloeschtemHerstellerWirft(\Closure $erzeuge): void
    {
        $this->expectException(GeloeschtesStammdatum::class);

        $erzeuge(new \DateTimeImmutable(self::JETZT));
    }

    public function testEigenschaftHaengtSichAnWarentyp(): void
    {
        $warentyp = new Warentyp('Laptop');

        $eigenschaft = new Eigenschaft($warentyp, 'Bildschirmgröße', EigenschaftDatentyp::Ganzzahl, 'Zoll', true);

        self::assertSame($warentyp, $eigenschaft->getWarentyp());
        self::assertSame([$eigenschaft], $warentyp->getEigenschaften()->toArray());
        self::assertSame(EigenschaftDatentyp::Ganzzahl, $eigenschaft->getDatentyp());
        self::assertSame('Zoll', $eigenschaft->getEinheit());
        self::assertTrue($eigenschaft->isPflicht());
    }
}
