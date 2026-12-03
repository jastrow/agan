<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Article\ProductAttributeDataType;
use App\Entity\ProductAttribute;
use App\Entity\ProductType;
use PHPUnit\Framework\TestCase;

final class ProductAttributeTest extends TestCase
{
    public function testUpdateSetsNameUnitRequired(): void
    {
        $productAttribute = new ProductAttribute(
            new ProductType('Smartphone'),
            'Speicher',
            ProductAttributeDataType::Integer,
        );

        $productAttribute->update('  Arbeitsspeicher ', '  GB ', true);

        self::assertSame('Arbeitsspeicher', $productAttribute->getName());
        self::assertSame('GB', $productAttribute->getUnit());
        self::assertTrue($productAttribute->isRequired());
    }

    public function testUpdateEmptyUnitBecomesNull(): void
    {
        $productAttribute = new ProductAttribute(
            new ProductType('Smartphone'),
            'Speicher',
            ProductAttributeDataType::Integer,
            'GB',
        );

        $productAttribute->update('Speicher', '   ', false);
        self::assertNull($productAttribute->getUnit());

        $productAttribute->update('Speicher', 'GB', false);
        $productAttribute->update('Speicher', null, false);
        self::assertNull($productAttribute->getUnit());
    }

    public function testChangeDataType(): void
    {
        $productAttribute = new ProductAttribute(
            new ProductType('Smartphone'),
            'Speicher',
            ProductAttributeDataType::Text,
        );

        $productAttribute->changeDataType(ProductAttributeDataType::Integer);

        self::assertSame(ProductAttributeDataType::Integer, $productAttribute->getDataType());
    }
}
