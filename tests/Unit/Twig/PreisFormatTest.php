<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PreisFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PreisFormatTest extends TestCase
{
    /** @return iterable<string, array{int, string}> */
    public static function preise(): iterable
    {
        yield 'null' => [0, '0,00 €'];
        yield 'tausender' => [123456, '1.234,56 €'];
        yield 'ein euro' => [100, '1,00 €'];
        yield 'fuenf cent' => [5, '0,05 €'];
        yield 'negativ' => [-5, '-0,05 €'];
        yield 'negativ gross' => [-123456, '-1.234,56 €'];
        yield 'million' => [100000000, '1.000.000,00 €'];
    }

    #[DataProvider('preise')]
    public function testFormatiertCentAlsEuroMitDeutschenTrennzeichen(int $cent, string $erwartet): void
    {
        self::assertSame($erwartet, (new PreisFormat())->preis($cent));
    }
}
