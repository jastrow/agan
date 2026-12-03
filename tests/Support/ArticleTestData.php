<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\ProductAttribute;
use App\Entity\ProductVersion;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;

/** Test data for the admin article pages: a smartphone with required attribute storage and an optional note. */
final readonly class ArticleTestData
{
    public function __construct(
        public ProductVersion $productVersion,
        public ProductAttribute $storage,
        public ProductAttribute $note,
    ) {
    }

    public static function smartphone(): self
    {
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $storage = ProductAttributeFactory::new()->required()->integer('GB')
            ->create(['productType' => $productType, 'name' => 'Speicher']);
        $note = ProductAttributeFactory::createOne(['productType' => $productType, 'name' => 'Hinweis']);
        $productModel = ProductModelFactory::createOne([
            'name' => 'Galaxy',
            'manufacturer' => ManufacturerFactory::createOne(['name' => 'Samsung']),
            'productType' => $productType,
        ]);
        $productVersion = ProductVersionFactory::createOne(['name' => 'S24', 'productModel' => $productModel]);

        return new self($productVersion, $storage, $note);
    }
}
