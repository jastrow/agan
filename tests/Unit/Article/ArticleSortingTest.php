<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\ArticleSorting;
use PHPUnit\Framework\TestCase;

final class ArticleSortingTest extends TestCase
{
    public function testLabel(): void
    {
        self::assertSame(
            ['Neueste', 'Preis aufsteigend', 'Preis absteigend'],
            array_map(static fn (ArticleSorting $s): string => $s->label(), ArticleSorting::cases()),
        );
    }
}
