<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PriceFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceFormatTest extends TestCase
{
    /** @return iterable<string, array{int, string}> */
    public static function prices(): iterable
    {
        yield 'zero' => [0, '0,00 €'];
        yield 'thousands' => [123456, '1.234,56 €'];
        yield 'one euro' => [100, '1,00 €'];
        yield 'five cents' => [5, '0,05 €'];
        yield 'negative' => [-5, '-0,05 €'];
        yield 'negative large' => [-123456, '-1.234,56 €'];
        yield 'million' => [100000000, '1.000.000,00 €'];
    }

    #[DataProvider('prices')]
    public function testFormatsCentsAsEuroWithGermanSeparators(int $cents, string $expected): void
    {
        self::assertSame($expected, (new PriceFormat())->price($cents));
    }
}
