<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Article\MasterDataDeleted;
use App\Article\ProductAttributeDataType;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\ProductAttribute;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use App\Entity\SoftDeletable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MasterDataTest extends TestCase
{
    private const string NOW = '2026-03-01 12:00:00';

    public function testModelKnowsManufacturerAndProductType(): void
    {
        $manufacturer = new Manufacturer('Apple');
        $productType = new ProductType('Smartphone');

        $productModel = new ProductModel($manufacturer, $productType, 'iPhone 15');

        self::assertSame($manufacturer, $productModel->getManufacturer());
        self::assertSame($productType, $productModel->getProductType());
        self::assertSame('iPhone 15', $productModel->getName());
        self::assertSame($productModel, (new ProductVersion($productModel, '128 GB'))->getProductModel());
    }

    /**
     * @return iterable<string, array{SoftDeletable&object}>
     */
    public static function masterData(): iterable
    {
        $manufacturer = new Manufacturer('Apple');
        $productType = new ProductType('Smartphone');
        $productModel = new ProductModel($manufacturer, $productType, 'iPhone 15');

        yield 'product type' => [new ProductType('Laptop')];
        yield 'manufacturer' => [new Manufacturer('Dell')];
        yield 'model' => [new ProductModel($manufacturer, $productType, 'iPhone 16')];
        yield 'version' => [new ProductVersion($productModel, '256 GB')];
        yield 'color' => [new Color('Schwarz')];
        yield 'attribute' => [new ProductAttribute(
            $productType,
            'Speicher',
            ProductAttributeDataType::Integer,
            'GB',
            true,
        )];
    }

    #[DataProvider('masterData')]
    public function testRenameChangesName(object $masterDataItem): void
    {
        \assert(method_exists($masterDataItem, 'rename') && method_exists($masterDataItem, 'getName'));

        $masterDataItem->rename('  Neuer Name ');

        self::assertSame('Neuer Name', $masterDataItem->getName());
    }

    #[DataProvider('masterData')]
    public function testDeleteSetsDeletedAt(SoftDeletable $masterDataItem): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        self::assertFalse($masterDataItem->isDeleted());
        self::assertNull($masterDataItem->getDeletedAt());

        $masterDataItem->markDeleted($now);

        self::assertTrue($masterDataItem->isDeleted());
        self::assertEquals($now, $masterDataItem->getDeletedAt());
    }

    public function testNameIsTrimmed(): void
    {
        $productType = new ProductType('  Laptop ');

        self::assertSame('Laptop', $productType->getName());
        self::assertSame('Dell', (new Manufacturer("\tDell\n"))->getName());
        self::assertSame('Rot', (new Color(' Rot '))->getName());
        self::assertSame(
            'RAM',
            (new ProductAttribute($productType, ' RAM ', ProductAttributeDataType::Text))->getName(),
        );
    }

    /**
     * @return iterable<string, array{\Closure(\DateTimeImmutable): object}>
     */
    public static function deletedReferences(): iterable
    {
        $now = new \DateTimeImmutable(self::NOW);

        yield 'model with deleted manufacturer' => [static function () use ($now): object {
            $manufacturer = new Manufacturer('Apple');
            $manufacturer->markDeleted($now);

            return new ProductModel($manufacturer, new ProductType('Smartphone'), 'iPhone');
        }];
        yield 'model with deleted product type' => [static function () use ($now): object {
            $productType = new ProductType('Smartphone');
            $productType->markDeleted($now);

            return new ProductModel(new Manufacturer('Apple'), $productType, 'iPhone');
        }];
        yield 'version with deleted model' => [static function () use ($now): object {
            $productModel = new ProductModel(new Manufacturer('Apple'), new ProductType('Smartphone'), 'iPhone');
            $productModel->markDeleted($now);

            return new ProductVersion($productModel, '128 GB');
        }];
        yield 'attribute with deleted product type' => [static function () use ($now): object {
            $productType = new ProductType('Smartphone');
            $productType->markDeleted($now);

            return new ProductAttribute($productType, 'Speicher', ProductAttributeDataType::Integer);
        }];
    }

    /**
     * @param \Closure(\DateTimeImmutable): object $create
     */
    #[DataProvider('deletedReferences')]
    public function testNewModelWithDeletedManufacturerThrows(\Closure $create): void
    {
        $this->expectException(MasterDataDeleted::class);

        $create(new \DateTimeImmutable(self::NOW));
    }

    public function testAttributeAttachesToProductType(): void
    {
        $productType = new ProductType('Laptop');

        $productAttribute = new ProductAttribute(
            $productType,
            'Bildschirmgröße',
            ProductAttributeDataType::Integer,
            'Zoll',
            true,
        );

        self::assertSame($productType, $productAttribute->getProductType());
        self::assertSame([$productAttribute], $productType->getAttributes()->toArray());
        self::assertSame(ProductAttributeDataType::Integer, $productAttribute->getDataType());
        self::assertSame('Zoll', $productAttribute->getUnit());
        self::assertTrue($productAttribute->isRequired());
    }
}
