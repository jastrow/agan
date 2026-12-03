<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\ArticleCondition;
use PHPUnit\Framework\TestCase;

final class ArticleConditionTest extends TestCase
{
    public function testHasExactlyFiveLevels(): void
    {
        self::assertSame(
            ['new', 'very_good', 'good', 'acceptable', 'defective'],
            array_map(static fn (ArticleCondition $z): string => $z->value, ArticleCondition::cases()),
        );
    }

    public function testUnknownValueIsRejected(): void
    {
        $this->expectException(\ValueError::class);
        ArticleCondition::from('kaputt');
    }

    public function testLabel(): void
    {
        self::assertSame(
            ['Neu', 'Sehr gut', 'Gut', 'Akzeptabel', 'Defekt'],
            array_map(static fn (ArticleCondition $z): string => $z->label(), ArticleCondition::cases()),
        );
    }
}
