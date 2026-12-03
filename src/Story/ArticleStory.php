<?php

declare(strict_types=1);

namespace App\Story;

use App\Article\ArticleCondition;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

#[AsFixture(name: 'articles')]
final class ArticleStory extends Story
{
    public function build(): void
    {
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $storage = ProductAttributeFactory::new()->integer('GB')->required()
            ->create(['productType' => $productType, 'name' => 'Speicher']);
        $productModel = ProductModelFactory::createOne([
            'productType' => $productType,
            'manufacturer' => ManufacturerFactory::createOne(['name' => 'Apple']),
            'name' => 'iPhone',
        ]);

        ArticleFactory::new()
            ->withAttributeValue(productAttribute: $storage, value: 256)
            ->create([
                'productVersion' => ProductVersionFactory::createOne([
                    'productModel' => $productModel,
                    'name' => '13 pro max',
                ]),
                'color' => ColorFactory::createOne(['name' => 'Obsidian']),
                'condition' => ArticleCondition::VeryGood,
                'price' => 64900,
                'description' => 'Gepflegtes Gerät ohne Gebrauchsspuren, inklusive Ladekabel.',
            ]);
    }
}
