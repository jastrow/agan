<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer;

use App\Customer\EmailNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function emailProvider(): iterable
    {
        yield 'already normalized' => ['max.muster@example.com', 'max.muster@example.com'];
        yield 'uppercase' => ['Max.Muster@Example.COM', 'max.muster@example.com'];
        yield 'surrounding spaces' => ['  max.muster@example.com  ', 'max.muster@example.com'];
        yield 'surrounding tab and line break' => ["\tMax.Muster@Example.com\n", 'max.muster@example.com'];
        yield 'umlauts (multibyte)' => ['ÄÖÜ@Exämple.DE', 'äöü@exämple.de'];
    }

    #[DataProvider('emailProvider')]
    public function testNormalizeTrimsAndLowercases(string $input, string $expected): void
    {
        self::assertSame($expected, EmailNormalizer::normalize($input));
    }
}
