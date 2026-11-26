<?php

declare(strict_types=1);

namespace App\Tests\Unit\Ware;

use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;

final class ZustandTest extends TestCase
{
    public function testHatGenauFuenfStufen(): void
    {
        self::assertSame(
            ['neu', 'sehr_gut', 'gut', 'akzeptabel', 'defekt'],
            array_map(static fn (Zustand $z): string => $z->value, Zustand::cases()),
        );
    }

    public function testUnbekannterWertWirdAbgelehnt(): void
    {
        $this->expectException(\ValueError::class);
        Zustand::from('kaputt');
    }

    public function testLabel(): void
    {
        self::assertSame(
            ['Neu', 'Sehr gut', 'Gut', 'Akzeptabel', 'Defekt'],
            array_map(static fn (Zustand $z): string => $z->label(), Zustand::cases()),
        );
    }
}
