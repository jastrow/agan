<?php

declare(strict_types=1);

namespace App\Tests\Unit\Ware;

use App\Ware\WarenSortierung;
use PHPUnit\Framework\TestCase;

final class WarenSortierungTest extends TestCase
{
    public function testLabel(): void
    {
        self::assertSame(
            ['Neueste', 'Preis aufsteigend', 'Preis absteigend'],
            array_map(static fn (WarenSortierung $s): string => $s->label(), WarenSortierung::cases()),
        );
    }
}
