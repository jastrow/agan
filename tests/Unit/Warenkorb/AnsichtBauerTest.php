<?php

declare(strict_types=1);

namespace App\Tests\Unit\Warenkorb;

use App\Entity\Bestellung;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Ware;
use App\Entity\Warentyp;
use App\Ware\Zustand;
use App\Warenkorb\Ansicht\AnsichtBauer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class AnsichtBauerTest extends TestCase
{
    public function testSummeNurAusSnapshotsVerfuegbarerPositionen(): void
    {
        $verfuegbar = $this->ware(1000);
        $verkauft = $this->ware(2000);
        $verkauft->verkaufen($this->bestellung(), new \DateTimeImmutable('2026-01-02'));
        $geloescht = $this->ware(4000);
        $geloescht->loeschen(new \DateTimeImmutable('2026-01-02'));

        $ansicht = (new AnsichtBauer())->baue([
            $this->eintrag($verfuegbar, 1000),
            $this->eintrag($verkauft, 2000),
            $this->eintrag($geloescht, 4000),
        ], $this->jetzt(), null);

        self::assertSame(1000, $ansicht->summe);
        self::assertSame(3, $ansicht->anzahl);
        self::assertCount(3, $ansicht->positionen);
        self::assertTrue($ansicht->positionen[0]->verfuegbar);
        self::assertFalse($ansicht->positionen[1]->verfuegbar);
        self::assertFalse($ansicht->positionen[2]->verfuegbar);
    }

    public function testGesperrteWareIstVerfuegbarUndInDerSumme(): void
    {
        $ware = $this->ware(1500);
        $ware->sperren($this->bestellung(), new \DateTimeImmutable('2026-01-01 01:00:00'));

        $ansicht = (new AnsichtBauer())->baue([$this->eintrag($ware, 1500)], $this->jetzt(), null);

        self::assertTrue($ansicht->positionen[0]->verfuegbar);
        self::assertSame(1500, $ansicht->summe);
    }

    public function testFremdGesperrteWareSetztGesperrtUndZaehltInDieSumme(): void
    {
        $ware = $this->ware(1500);
        $ware->sperren($this->bestellung(), new \DateTimeImmutable('2026-01-01 01:00:00'));

        $ansicht = (new AnsichtBauer())->baue([$this->eintrag($ware, 1500)], $this->jetzt(), Uuid::v7());

        self::assertTrue($ansicht->positionen[0]->gesperrt);
        self::assertFalse($ansicht->positionen[0]->inEigenerBestellung);
        self::assertTrue($ansicht->positionen[0]->verfuegbar);
        self::assertSame(1500, $ansicht->summe);
    }

    public function testFremdGesperrteWareOhneEigeneBestellungIstGesperrt(): void
    {
        $ware = $this->ware(1500);
        $ware->sperren($this->bestellung(), new \DateTimeImmutable('2026-01-01 01:00:00'));

        $ansicht = (new AnsichtBauer())->baue([$this->eintrag($ware, 1500)], $this->jetzt(), null);

        self::assertTrue($ansicht->positionen[0]->gesperrt);
        self::assertFalse($ansicht->positionen[0]->inEigenerBestellung);
    }

    public function testWareInEigenerBestellungSetztInEigenerBestellung(): void
    {
        $ware = $this->ware(1500);
        $eigene = $this->bestellung();
        $ware->sperren($eigene, new \DateTimeImmutable('2026-01-01 01:00:00'));

        $ansicht = (new AnsichtBauer())->baue([$this->eintrag($ware, 1500)], $this->jetzt(), $eigene->getId());

        self::assertTrue($ansicht->positionen[0]->inEigenerBestellung);
        self::assertFalse($ansicht->positionen[0]->gesperrt);
        self::assertSame(1500, $ansicht->summe);
    }

    public function testAbgelaufeneSperreSetztKeinFlag(): void
    {
        $ware = $this->ware(1500);
        $eigene = $this->bestellung();
        $ware->sperren($eigene, new \DateTimeImmutable('2025-12-31 23:00:00'));

        $fremd = (new AnsichtBauer())->baue([$this->eintrag($ware, 1500)], $this->jetzt(), Uuid::v7());
        $eigen = (new AnsichtBauer())->baue([$this->eintrag($ware, 1500)], $this->jetzt(), $eigene->getId());

        foreach ([$fremd, $eigen] as $ansicht) {
            self::assertFalse($ansicht->positionen[0]->gesperrt);
            self::assertFalse($ansicht->positionen[0]->inEigenerBestellung);
        }
    }

    public function testUngesperrteWareHatKeineFlags(): void
    {
        $eintrag = $this->eintrag($this->ware(100), 100);
        $ansicht = (new AnsichtBauer())->baue([$eintrag], $this->jetzt(), Uuid::v7());

        self::assertFalse($ansicht->positionen[0]->gesperrt);
        self::assertFalse($ansicht->positionen[0]->inEigenerBestellung);
    }

    public function testPreisabweichungZeigtAktuellenPreisUndBehaeltSnapshotInDerSumme(): void
    {
        $ware = $this->ware(1200);

        $eintraege = [$this->eintrag($ware, 1000), $this->eintrag($this->ware(500), 500)];
        $ansicht = (new AnsichtBauer())->baue($eintraege, $this->jetzt(), null);

        self::assertSame(1000, $ansicht->positionen[0]->preisSnapshot);
        self::assertSame(1200, $ansicht->positionen[0]->aktuellerPreis);
        self::assertTrue($ansicht->positionen[0]->preisAbweichung);
        self::assertFalse($ansicht->positionen[1]->preisAbweichung);
        self::assertSame(1500, $ansicht->summe);
    }

    public function testUnbekannteWareHatKeinenAktuellenPreisUndIstNichtVerfuegbar(): void
    {
        $ansicht = (new AnsichtBauer())->baue([
            [
                'positionId' => null,
                'wareId' => Uuid::v7(),
                'snapshot' => 700,
                'am' => new \DateTimeImmutable('2026-01-01'),
                'ware' => null,
            ],
        ], $this->jetzt(), null);

        $position = $ansicht->positionen[0];
        self::assertNull($position->positionId);
        self::assertNull($position->aktuellerPreis);
        self::assertNull($position->ware);
        self::assertFalse($position->preisAbweichung);
        self::assertFalse($position->verfuegbar);
        self::assertSame(0, $ansicht->summe);
    }

    public function testLeereListeErgibtLeereAnsicht(): void
    {
        $ansicht = (new AnsichtBauer())->baue([], $this->jetzt(), null);

        self::assertSame([], $ansicht->positionen);
        self::assertSame(0, $ansicht->summe);
        self::assertSame(0, $ansicht->anzahl);
    }

    /**
     * @return array{positionId: ?Uuid, wareId: Uuid, snapshot: int, am: \DateTimeImmutable, ware: ?Ware}
     */
    private function eintrag(Ware $ware, int $snapshot): array
    {
        return [
            'positionId' => Uuid::v7(),
            'wareId' => $ware->getId(),
            'snapshot' => $snapshot,
            'am' => new \DateTimeImmutable('2026-01-01'),
            'ware' => $ware,
        ];
    }

    private function jetzt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-01-01 00:00:00');
    }

    private function ware(int $preis): Ware
    {
        return new Ware(
            new Version(new Modell(new Hersteller('Apple'), new Warentyp('Smartphone'), 'iPhone'), '13'),
            new Farbe('Schwarz'),
            Zustand::Gut,
            $preis,
            'Beschreibung',
            new \DateTimeImmutable('2026-01-01'),
        );
    }

    private function bestellung(): Bestellung
    {
        return new Bestellung(null, new \DateTimeImmutable('2026-01-01'));
    }
}
