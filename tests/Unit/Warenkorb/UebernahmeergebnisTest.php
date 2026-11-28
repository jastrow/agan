<?php

declare(strict_types=1);

namespace App\Tests\Unit\Warenkorb;

use App\Warenkorb\Ablehnung;
use App\Warenkorb\Ablehnungsgrund;
use App\Warenkorb\Uebernahmeergebnis;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class UebernahmeergebnisTest extends TestCase
{
    public function testToArrayLiefertWareIdUndGrundAlsSkalare(): void
    {
        $id = Uuid::v7();
        $ergebnis = new Uebernahmeergebnis([Uuid::v7()], [new Ablehnung($id, Ablehnungsgrund::Verkauft)]);

        self::assertTrue($ergebnis->hatAblehnungen());
        self::assertSame([['wareId' => $id->toRfc4122(), 'grund' => 'verkauft']], $ergebnis->toArray());
    }

    public function testOhneAblehnungenHatKeineAblehnungen(): void
    {
        $ergebnis = new Uebernahmeergebnis([Uuid::v7()], []);

        self::assertFalse($ergebnis->hatAblehnungen());
        self::assertSame([], $ergebnis->toArray());
    }
}
