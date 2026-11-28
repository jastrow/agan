<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Ware;
use App\Entity\Warenkorb;
use App\Entity\Warentyp;
use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class WarenkorbTest extends TestCase
{
    private const string T0 = '2026-03-01 12:00:00';

    public function testHinzufuegenSpeichertSnapshotUndZeitpunkt(): void
    {
        $korb = $this->korb();
        $ware = $this->ware();
        $am = new \DateTimeImmutable('2026-03-02 09:00:00');

        $position = $korb->hinzufuegen($ware, 1234, $am);

        self::assertSame($ware, $position->getWare());
        self::assertSame(1234, $position->getPreisSnapshot());
        self::assertEquals($am, $position->getHinzugefuegtAm());
        self::assertTrue($korb->enthaelt($ware->getId()));
        self::assertSame(1, $korb->anzahlPositionen());
    }

    public function testEntferneWarenEntferntNurDieGenanntenPositionen(): void
    {
        $korb = $this->korb();
        $a = $this->ware();
        $b = $this->ware();
        $c = $this->ware();
        foreach ([$a, $b, $c] as $ware) {
            $korb->hinzufuegen($ware, 100, new \DateTimeImmutable(self::T0));
        }

        $korb->entferneWaren([$a->getId(), $c->getId(), Uuid::v7()]);

        self::assertSame(1, $korb->anzahlPositionen());
        self::assertTrue($korb->enthaelt($b->getId()));
    }

    public function testDuplikatWirftLogicException(): void
    {
        $korb = $this->korb();
        $ware = $this->ware();
        $korb->hinzufuegen($ware, 100, new \DateTimeImmutable(self::T0));

        $this->expectException(\LogicException::class);
        $korb->hinzufuegen($ware, 100, new \DateTimeImmutable(self::T0));
    }

    public function testUeberLimitWirftLogicException(): void
    {
        $korb = $this->korb();
        for ($i = 0; $i < Warenkorb::MAX_POSITIONEN; ++$i) {
            $korb->hinzufuegen($this->ware(), 100, new \DateTimeImmutable(self::T0));
        }
        self::assertSame(50, $korb->anzahlPositionen());

        $this->expectException(\LogicException::class);
        $korb->hinzufuegen($this->ware(), 100, new \DateTimeImmutable(self::T0));
    }

    public function testEntferneFremdePositionLiefertFalse(): void
    {
        $korb = $this->korb();
        $fremd = $this->korb()->hinzufuegen($this->ware(), 100, new \DateTimeImmutable(self::T0));
        $eigene = $korb->hinzufuegen($this->ware(), 100, new \DateTimeImmutable(self::T0));

        self::assertFalse($korb->entferne($fremd->getId()));
        self::assertFalse($korb->entferne(Uuid::v7()));
        self::assertSame(1, $korb->anzahlPositionen());
        self::assertTrue($korb->entferne($eigene->getId()));
        self::assertSame(0, $korb->anzahlPositionen());
    }

    private function korb(): Warenkorb
    {
        return new Warenkorb(
            new Customer(
                'a@example.com',
                'hash',
                Salutation::from('herr'),
                'A',
                'B',
                new \DateTimeImmutable('1990-01-01'),
            ),
            new \DateTimeImmutable(self::T0),
        );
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
