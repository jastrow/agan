<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Article\ArticleCondition;
use App\Article\ProductAttributeDataType;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\ProductAttribute;
use App\Entity\ProductAttributeValue;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use PHPUnit\Framework\TestCase;

final class ProductAttributeValueTest extends TestCase
{
    public function testIntegerEndsUpInValueInteger(): void
    {
        $value = $this->valueFor(ProductAttributeDataType::Integer, 256);

        self::assertSame(256, $value->getValueInteger());
        self::assertNull($value->getValueText());
        self::assertSame(256, $value->getValue());
    }

    public function testTextEndsUpInValueText(): void
    {
        $value = $this->valueFor(ProductAttributeDataType::Text, 'Obsidian');

        self::assertSame('Obsidian', $value->getValueText());
        self::assertNull($value->getValueInteger());
        self::assertSame('Obsidian', $value->getValue());
    }

    private function valueFor(ProductAttributeDataType $dataType, int|string $value): ProductAttributeValue
    {
        $productType = new ProductType('Smartphone');
        $productAttribute = new ProductAttribute($productType, 'Merkmal', $dataType);
        $productVersion = new ProductVersion(new ProductModel(new Manufacturer('Apple'), $productType, 'iPhone'), '13');
        $now = new \DateTimeImmutable('2026-03-01');
        $article = new Article($productVersion, new Color('Schwarz'), ArticleCondition::Good, 100, 'Text', $now);
        $article->setAttributeValue($productAttribute, $value, new \DateTimeImmutable('2026-03-01'));

        return $article->getAttributeValues()->first() ?: throw new \LogicException('Kein Wert');
    }
}
