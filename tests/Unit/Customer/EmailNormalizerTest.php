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
        yield 'bereits normalisiert' => ['max.muster@example.com', 'max.muster@example.com'];
        yield 'Großbuchstaben' => ['Max.Muster@Example.COM', 'max.muster@example.com'];
        yield 'Leerzeichen außen' => ['  max.muster@example.com  ', 'max.muster@example.com'];
        yield 'Tab und Zeilenumbruch außen' => ["\tMax.Muster@Example.com\n", 'max.muster@example.com'];
        yield 'Umlaute (multibyte)' => ['ÄÖÜ@Exämple.DE', 'äöü@exämple.de'];
    }

    #[DataProvider('emailProvider')]
    public function testNormalizeTrimsAndLowercases(string $input, string $expected): void
    {
        self::assertSame($expected, EmailNormalizer::normalize($input));
    }
}
