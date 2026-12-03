<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Repository\ProductAttributeValueRepository;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ProductAttributeFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ProductAttributeValueRepositoryTest extends KernelTestCase
{
    public function testExistsForAttribute(): void
    {
        $withValue = ProductAttributeFactory::createOne();
        $withoutValue = ProductAttributeFactory::createOne();
        $onlyDeletedArticle = ProductAttributeFactory::createOne();
        ArticleFactory::new()->withAttributeValue($withValue, 'x')->create();
        ArticleFactory::new()->deleted()->withAttributeValue($onlyDeletedArticle, 'y')->create();

        $repository = self::getContainer()->get(ProductAttributeValueRepository::class);
        self::assertInstanceOf(ProductAttributeValueRepository::class, $repository);

        self::assertTrue($repository->existsFor($withValue));
        self::assertFalse($repository->existsFor($withoutValue));
        self::assertTrue($repository->existsFor($onlyDeletedArticle));
    }
}
