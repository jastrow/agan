<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\ProductAttributeDataType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductAttributeDataTypeTest extends TestCase
{
    #[DataProvider('cases')]
    public function testPasses(ProductAttributeDataType $type, int|string $value, bool $expected): void
    {
        self::assertSame($expected, $type->matches($value));
    }

    /**
     * @return iterable<string, array{ProductAttributeDataType, int|string, bool}>
     */
    public static function cases(): iterable
    {
        yield 'integer with int' => [ProductAttributeDataType::Integer, 5, true];
        yield 'integer with string' => [ProductAttributeDataType::Integer, '5', false];
        yield 'text with string' => [ProductAttributeDataType::Text, 'x', true];
        yield 'text with int' => [ProductAttributeDataType::Text, 5, false];
    }
}
