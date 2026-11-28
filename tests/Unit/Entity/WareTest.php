<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Bestellung;
use App\Entity\Eigenschaft;
use App\Entity\Eigenschaftswert;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Ware;
use App\Entity\Warentyp;
use App\Ware\EigenschaftDatentyp;
use App\Ware\GeloeschtesStammdatum;
use App\Ware\Zustand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WareTest extends TestCase
{
    private const string T0 = '2026-03-01 12:00:00';
    private const string T1 = '2026-03-02 08:30:00';

    public function testNeueWareSetztEingestelltAmUndDefaults(): void
    {
        $ware = $this->ware();

        self::assertEquals(new \DateTimeImmutable(self::T0), $ware->getEingestelltAm());
        self::assertEquals(new \DateTimeImmutable(self::T0), $ware->getGeaendertAm());
        self::assertFalse($ware->isGesperrt(new \DateTimeImmutable(self::T0)));
        self::assertFalse($ware->isVerkauft());
        self::assertNull($ware->getVerkauftAm());
        self::assertNull($ware->getBestellung());
        self::assertNull($ware->getLockedUntil());
        self::assertNull($ware->getLockedBy());
        self::assertFalse($ware->isGeloescht());
        self::assertCount(0, $ware->getEigenschaftswerte());
    }

    public function testLeitetModellHerstellerWarentypUeberVersionAb(): void
    {
        $hersteller = new Hersteller('Apple');
        $warentyp = new Warentyp('Smartphone');
        $modell = new Modell($hersteller, $warentyp, 'iPhone 13');
        $ware = $this->ware(new Version($modell, 'pro max'));

        self::assertSame($modell, $ware->getModell());
        self::assertSame($hersteller, $ware->getHersteller());
        self::assertSame($warentyp, $ware->getWarentyp());
    }

    public function testSetzeEigenschaftswertAktualisiertVorhandenenWert(): void
    {
        $ware = $this->ware();
        $eigenschaft = new Eigenschaft($ware->getWarentyp(), 'Speicher', EigenschaftDatentyp::Ganzzahl, 'GB');
        $ware->setzeEigenschaftswert($eigenschaft, 128, new \DateTimeImmutable(self::T0));
        $erster = $ware->getEigenschaftswerte()->first();
        self::assertInstanceOf(Eigenschaftswert::class, $erster);

        $ware->setzeEigenschaftswert($eigenschaft, 256, new \DateTimeImmutable(self::T1));

        self::assertCount(1, $ware->getEigenschaftswerte());
        self::assertSame($erster, $ware->getEigenschaftswerte()->first());
        self::assertSame(256, $erster->getWert());
        self::assertEquals(new \DateTimeImmutable(self::T1), $ware->getGeaendertAm());

        $ware->entferneEigenschaftswert($eigenschaft, new \DateTimeImmutable('2026-03-03'));
        self::assertCount(0, $ware->getEigenschaftswerte());
        self::assertEquals(new \DateTimeImmutable('2026-03-03'), $ware->getGeaendertAm());
    }

    public function testAendernAktualisiertGeaendertAm(): void
    {
        $ware = $this->ware();
        $version = new Version($ware->getModell(), 'neu');
        $farbe = new Farbe('Rot');

        $ware->aendern($version, $farbe, Zustand::Defekt, 0, 'Neu beschrieben', new \DateTimeImmutable(self::T1));

        self::assertSame($version, $ware->getVersion());
        self::assertSame($farbe, $ware->getFarbe());
        self::assertSame(Zustand::Defekt, $ware->getZustand());
        self::assertSame(0, $ware->getPreis());
        self::assertSame('Neu beschrieben', $ware->getBeschreibung());
        self::assertEquals(new \DateTimeImmutable(self::T1), $ware->getGeaendertAm());
        self::assertEquals(new \DateTimeImmutable(self::T0), $ware->getEingestelltAm());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function geloeschteReferenzen(): iterable
    {
        foreach (['Hersteller', 'Warentyp', 'Modell', 'Version', 'Farbe'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('geloeschteReferenzen')]
    public function testNeueWareMitGeloeschtemStammdatumWirft(string $geloeschte): void
    {
        $hersteller = new Hersteller('Apple');
        $warentyp = new Warentyp('Smartphone');
        $modell = new Modell($hersteller, $warentyp, 'iPhone');
        $version = new Version($modell, '13');
        $farbe = new Farbe('Schwarz');
        $referenz = match ($geloeschte) {
            'Hersteller' => $hersteller,
            'Warentyp' => $warentyp,
            'Modell' => $modell,
            'Version' => $version,
            default => $farbe,
        };
        $referenz->loeschen(new \DateTimeImmutable(self::T0));

        $this->expectException(GeloeschtesStammdatum::class);
        new Ware($version, $farbe, Zustand::Gut, 10, 'Text', new \DateTimeImmutable(self::T0));
    }

    public function testEigenschaftswertMitGeloeschterEigenschaftWirft(): void
    {
        $ware = $this->ware();
        $eigenschaft = new Eigenschaft($ware->getWarentyp(), 'Speicher', EigenschaftDatentyp::Ganzzahl);
        $eigenschaft->loeschen(new \DateTimeImmutable(self::T0));

        $this->expectException(GeloeschtesStammdatum::class);
        $ware->setzeEigenschaftswert($eigenschaft, 128, new \DateTimeImmutable(self::T1));
    }

    public function testAendernMitUnveraendertGeloeschterVersionIstErlaubt(): void
    {
        $ware = $this->ware();
        $ware->getVersion()->loeschen(new \DateTimeImmutable(self::T0));
        $ware->getFarbe()->loeschen(new \DateTimeImmutable(self::T0));

        $jetzt = new \DateTimeImmutable(self::T1);
        $ware->aendern($ware->getVersion(), $ware->getFarbe(), Zustand::Gut, 55, 'Geändert', $jetzt);

        self::assertSame(55, $ware->getPreis());
        self::assertEquals(new \DateTimeImmutable(self::T1), $ware->getGeaendertAm());

        $geloescht = new Farbe('Alt');
        $geloescht->loeschen(new \DateTimeImmutable(self::T0));
        $this->expectException(GeloeschtesStammdatum::class);
        $ware->aendern($ware->getVersion(), $geloescht, Zustand::Gut, 55, 'x', new \DateTimeImmutable(self::T1));
    }

    public function testVerkaufenSetztVerkauftVerkauftAmUndBestellung(): void
    {
        $ware = $this->ware();
        $bestellung = $this->bestellung();
        $am = new \DateTimeImmutable(self::T1);

        $ware->verkaufen($bestellung, $am);

        self::assertTrue($ware->isVerkauft());
        self::assertEquals($am, $ware->getVerkauftAm());
        self::assertSame($bestellung, $ware->getBestellung());
        self::assertEquals(new \DateTimeImmutable(self::T0), $ware->getGeaendertAm());
    }

    public function testVerkaufenEntferntDieSperre(): void
    {
        $ware = $this->ware();
        $bestellung = $this->bestellung();
        $ware->sperren($bestellung, new \DateTimeImmutable('2026-03-01 13:00:00'));

        $ware->verkaufen($bestellung, new \DateTimeImmutable(self::T1));

        self::assertNull($ware->getLockedUntil());
        self::assertNull($ware->getLockedBy());
    }

    public function testVerkaufenEinerVerkauftenWareWirft(): void
    {
        $ware = $this->ware();
        $ware->verkaufen($this->bestellung(), new \DateTimeImmutable(self::T1));

        $this->expectException(\LogicException::class);
        $ware->verkaufen($this->bestellung(), new \DateTimeImmutable(self::T1));
    }

    public function testSperrenSetztLockedUntilUndLockedBy(): void
    {
        $ware = $this->ware();
        $bestellung = $this->bestellung();
        $bis = new \DateTimeImmutable('2026-03-01 13:00:00');

        $ware->sperren($bestellung, $bis);

        self::assertEquals($bis, $ware->getLockedUntil());
        self::assertSame($bestellung, $ware->getLockedBy());
        self::assertFalse($ware->isVerkauft());
        self::assertTrue($ware->isGesperrt(new \DateTimeImmutable('2026-03-01 12:30:00')));
        self::assertSame($bestellung, $ware->aktiveSperreVon(new \DateTimeImmutable('2026-03-01 12:30:00')));
    }

    public function testAbgelaufeneSperreGiltAlsFreiGrenzeIstFrei(): void
    {
        $ware = $this->ware();
        $ware->sperren($this->bestellung(), new \DateTimeImmutable('2026-03-01 13:00:00'));

        self::assertTrue($ware->isGesperrt(new \DateTimeImmutable('2026-03-01 12:59:59')));
        self::assertFalse($ware->isGesperrt(new \DateTimeImmutable('2026-03-01 13:00:00')));
        self::assertNull($ware->aktiveSperreVon(new \DateTimeImmutable('2026-03-01 13:00:00')));
        self::assertFalse($ware->isGesperrt(new \DateTimeImmutable('2026-03-01 13:00:01')));
    }

    public function testFreigebenDurchEigeneBestellungHebtSperreAuf(): void
    {
        $ware = $this->ware();
        $bestellung = $this->bestellung();
        $ware->sperren($bestellung, new \DateTimeImmutable('2026-03-01 13:00:00'));

        $ware->freigeben($bestellung);

        self::assertNull($ware->getLockedBy());
        self::assertNull($ware->getLockedUntil());
    }

    public function testFreigebenDurchFremdeBestellungHatKeineWirkung(): void
    {
        $ware = $this->ware();
        $bestellung = $this->bestellung();
        $bis = new \DateTimeImmutable('2026-03-01 13:00:00');
        $ware->sperren($bestellung, $bis);

        $ware->freigeben($this->bestellung());

        self::assertSame($bestellung, $ware->getLockedBy());
        self::assertEquals($bis, $ware->getLockedUntil());
    }

    public function testErsetzeEigenschaftswerteAktualisiertVorhandenenWertStattZuErsetzen(): void
    {
        $ware = $this->ware();
        $eigenschaft = new Eigenschaft($ware->getWarentyp(), 'Speicher', EigenschaftDatentyp::Ganzzahl, 'GB');
        $ware->setzeEigenschaftswert($eigenschaft, 128, new \DateTimeImmutable(self::T0));
        $vorher = $ware->getEigenschaftswerte()->first();

        $ware->ersetzeEigenschaftswerte([[$eigenschaft, 256]], new \DateTimeImmutable(self::T1));

        self::assertCount(1, $ware->getEigenschaftswerte());
        $nachher = $ware->getEigenschaftswerte()->first();
        self::assertSame($vorher, $nachher);
        self::assertInstanceOf(Eigenschaftswert::class, $nachher);
        self::assertSame(256, $nachher->getWert());
    }

    public function testErsetzeEigenschaftswerteEntferntFehlendeUndFuegtNeueHinzu(): void
    {
        $ware = $this->ware();
        $alt = new Eigenschaft($ware->getWarentyp(), 'Alt', EigenschaftDatentyp::Text);
        $neu = new Eigenschaft($ware->getWarentyp(), 'Neu', EigenschaftDatentyp::Text);
        $ware->setzeEigenschaftswert($alt, 'a', new \DateTimeImmutable(self::T0));

        $ware->ersetzeEigenschaftswerte([[$neu, 'n']], new \DateTimeImmutable(self::T1));

        self::assertCount(1, $ware->getEigenschaftswerte());
        $wert = $ware->getEigenschaftswerte()->first();
        self::assertInstanceOf(Eigenschaftswert::class, $wert);
        self::assertSame($neu, $wert->getEigenschaft());
    }

    public function testErsetzeEigenschaftswerteSetztGeaendertAm(): void
    {
        $ware = $this->ware();

        $ware->ersetzeEigenschaftswerte([], new \DateTimeImmutable(self::T1));

        self::assertEquals(new \DateTimeImmutable(self::T1), $ware->getGeaendertAm());
    }

    public function testGetBestellungIdLiefertUuid(): void
    {
        $ware = $this->ware();
        self::assertNull($ware->getBestellungId());

        $bestellung = $this->bestellung();
        $ware->verkaufen($bestellung, new \DateTimeImmutable(self::T1));

        self::assertEquals($bestellung->getId(), $ware->getBestellungId());
    }

    private function bestellung(): Bestellung
    {
        return new Bestellung(null, new \DateTimeImmutable(self::T0));
    }

    public function testEigenschaftswerteNachNameSortiertNachNameUndId(): void
    {
        $ware = $this->ware();
        $zeta = new Eigenschaft($ware->getWarentyp(), 'Zeta', EigenschaftDatentyp::Text);
        $gleichA = new Eigenschaft($ware->getWarentyp(), 'Alpha', EigenschaftDatentyp::Text);
        $gleichB = new Eigenschaft($ware->getWarentyp(), 'Alpha', EigenschaftDatentyp::Text);
        foreach ([$zeta, $gleichA, $gleichB] as $eigenschaft) {
            $ware->setzeEigenschaftswert($eigenschaft, 'x', new \DateTimeImmutable(self::T0));
        }

        $erwartet = [$gleichA, $gleichB];
        usort(
            $erwartet,
            static fn (Eigenschaft $a, Eigenschaft $b): int => $a->getId()->toRfc4122() <=> $b->getId()->toRfc4122(),
        );
        $erwartet[] = $zeta;

        $ids = array_map(
            static fn (Eigenschaftswert $w): string => $w->getEigenschaft()->getId()->toRfc4122(),
            $ware->eigenschaftswerteNachName(),
        );

        self::assertSame(array_map(static fn (Eigenschaft $e): string => $e->getId()->toRfc4122(), $erwartet), $ids);
    }

    private function ware(?Version $version = null): Ware
    {
        $version ??= new Version(new Modell(new Hersteller('Apple'), new Warentyp('Smartphone'), 'iPhone'), '13');

        return new Ware(
            $version,
            new Farbe('Schwarz'),
            Zustand::Gut,
            1000,
            'Beschreibung',
            new \DateTimeImmutable(self::T0),
        );
    }
}
