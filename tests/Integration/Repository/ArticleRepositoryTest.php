<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Article\ArticleSorting;
use App\Entity\Article;
use App\Repository\ArticleRepository;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

use function Zenstruck\Foundry\Persistence\save;

final class ArticleRepositoryTest extends KernelTestCase
{
    public function testFindPageSortsByListedAtDescending(): void
    {
        $oldArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-01-01')]);
        $newArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-03-01')]);
        $middle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-02-01')]);

        $page = $this->repository()->findPage(1, 10, false, null);

        self::assertSame(
            [$newArticle->getId()->toRfc4122(), $middle->getId()->toRfc4122(), $oldArticle->getId()->toRfc4122()],
            $this->ids($page->items),
        );
        self::assertSame(3, $page->total);
    }

    public function testFilterSold(): void
    {
        $free = ArticleFactory::createOne();
        $sold = ArticleFactory::new()->sold()->create();
        $repository = $this->repository();

        self::assertSame([$sold->getId()->toRfc4122()], $this->ids(
            $repository->findPage(1, 10, false, true)->items,
        ));
        self::assertSame([$free->getId()->toRfc4122()], $this->ids(
            $repository->findPage(1, 10, false, false)->items,
        ));
        self::assertSame(2, $repository->findPage(1, 10, false, null)->total);
    }

    public function testFilterDeleted(): void
    {
        $active = ArticleFactory::createOne();
        $deleted = ArticleFactory::new()->deleted()->create();
        $repository = $this->repository();

        self::assertSame([$active->getId()->toRfc4122()], $this->ids(
            $repository->findPage(1, 10, false, null)->items,
        ));
        self::assertSame([$deleted->getId()->toRfc4122()], $this->ids(
            $repository->findPage(1, 10, true, null)->items,
        ));
    }

    public function testLimitCountsArticlesNotJoinRows(): void
    {
        $productType = ProductTypeFactory::createOne();
        $productModel = ProductModelFactory::createOne(['productType' => $productType]);
        $productVersion = ProductVersionFactory::createOne(['productModel' => $productModel]);
        $attributes = ProductAttributeFactory::createMany(3, ['productType' => $productType]);
        for ($i = 0; $i < 3; ++$i) {
            $factory = ArticleFactory::new()->with(['productVersion' => $productVersion]);
            foreach ($attributes as $productAttribute) {
                $factory = $factory->withAttributeValue($productAttribute, 'x');
            }
            $factory->create();
        }

        $page = $this->repository()->findPage(1, 2, false, null);

        self::assertCount(2, $page->items);
        self::assertSame(3, $page->total);

        $second = $this->repository()->findPage(2, 2, false, null);
        self::assertCount(1, $second->items);
    }

    public function testFindPageLoadsReferencesAndAttributeValuesEagerly(): void
    {
        $productAttribute = ProductAttributeFactory::createOne();
        ArticleFactory::new()->withAttributeValue($productAttribute, 'x')->create();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $page = $this->repository()->findPage(1, 10, false, null);

        self::assertCount(1, $page->items);
        $article = $page->items[0];
        self::assertInstanceOf(Article::class, $article);
        $productVersion = $article->getProductVersion();
        self::assertFalse((new \ReflectionClass($productVersion))->isUninitializedLazyObject($productVersion));
        $color = $article->getColor();
        self::assertFalse((new \ReflectionClass($color))->isUninitializedLazyObject($color));
        $productModel = $article->getProductModel();
        self::assertFalse((new \ReflectionClass($productModel))->isUninitializedLazyObject($productModel));
        $manufacturer = $productModel->getManufacturer();
        self::assertFalse((new \ReflectionClass($manufacturer))->isUninitializedLazyObject($manufacturer));
        $productType = $productModel->getProductType();
        self::assertFalse((new \ReflectionClass($productType))->isUninitializedLazyObject($productType));
        $values = $article->getAttributeValues();
        self::assertInstanceOf(PersistentCollection::class, $values);
        self::assertTrue($values->isInitialized());
        $value = $values->first();
        self::assertNotFalse($value);
        $e = $value->getProductAttribute();
        self::assertFalse((new \ReflectionClass($e))->isUninitializedLazyObject($e));
    }

    public function testFindWithDetailsAlsoReturnsDeleted(): void
    {
        $deleted = ArticleFactory::new()->deleted()->create();
        $repository = $this->repository();

        self::assertNotNull($repository->findWithDetails($deleted->getId()));
        self::assertNull($repository->findActiveWithDetails($deleted->getId()));
        self::assertNull($repository->findWithDetails(\Symfony\Component\Uid\Uuid::v7()));
    }

    public function testCatalogPageContainsNeitherSoldNorDeletedArticles(): void
    {
        $free = ArticleFactory::createOne();
        ArticleFactory::new()->sold()->create();
        ArticleFactory::new()->deleted()->create();

        $page = $this->repository()->findCatalogPage(1, 10, ArticleSorting::ListedAtDesc);

        self::assertSame([$free->getId()->toRfc4122()], $this->ids($page->items));
        self::assertSame(1, $page->total);
    }

    public function testCatalogPageContainsReservedArticle(): void
    {
        $reserved = ArticleFactory::new()->reserved()->create();

        $page = $this->repository()->findCatalogPage(1, 10, ArticleSorting::ListedAtDesc);

        self::assertSame([$reserved->getId()->toRfc4122()], $this->ids($page->items));
    }

    public function testCatalogPageContainsArticleWithDeletedMasterData(): void
    {
        $color = ColorFactory::createOne();
        $article = ArticleFactory::createOne(['color' => $color]);
        $color->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($color);
        $manufacturer = $article->getManufacturer();
        $manufacturer->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($manufacturer);

        $page = $this->repository()->findCatalogPage(1, 10, ArticleSorting::ListedAtDesc);

        self::assertSame([$article->getId()->toRfc4122()], $this->ids($page->items));
    }

    public function testCatalogPageFiltersByProductType(): void
    {
        $hits = ArticleFactory::createOne();
        ArticleFactory::createOne();

        $page = $this->repository()->findCatalogPage(
            1,
            10,
            ArticleSorting::ListedAtDesc,
            productType: $hits->getProductType()->getId(),
        );

        self::assertSame([$hits->getId()->toRfc4122()], $this->ids($page->items));
    }

    public function testCatalogPageFiltersByManufacturer(): void
    {
        $hits = ArticleFactory::createOne();
        ArticleFactory::createOne();

        $page = $this->repository()->findCatalogPage(
            1,
            10,
            ArticleSorting::ListedAtDesc,
            manufacturer: $hits->getManufacturer()->getId(),
        );

        self::assertSame([$hits->getId()->toRfc4122()], $this->ids($page->items));
    }

    public function testCatalogPageFiltersByModel(): void
    {
        $hits = ArticleFactory::createOne();
        ArticleFactory::createOne();

        $page = $this->repository()->findCatalogPage(
            1,
            10,
            ArticleSorting::ListedAtDesc,
            productModel: $hits->getProductModel()->getId(),
        );

        self::assertSame([$hits->getId()->toRfc4122()], $this->ids($page->items));
    }

    public function testCatalogPageFiltersByVersion(): void
    {
        $hits = ArticleFactory::createOne();
        ArticleFactory::createOne();

        $page = $this->repository()->findCatalogPage(
            1,
            10,
            ArticleSorting::ListedAtDesc,
            productVersion: $hits->getProductVersion()->getId(),
        );

        self::assertSame([$hits->getId()->toRfc4122()], $this->ids($page->items));
    }

    public function testCatalogPageCombinesFiltersWithAnd(): void
    {
        $manufacturer = ManufacturerFactory::createOne();
        $productType = ProductTypeFactory::createOne();
        $productModel = ProductModelFactory::createOne([
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);
        $otherTypeModel = ProductModelFactory::createOne(['manufacturer' => $manufacturer]);
        $hits = ArticleFactory::createOne([
            'productVersion' => ProductVersionFactory::createOne(['productModel' => $productModel]),
        ]);
        ArticleFactory::createOne([
            'productVersion' => ProductVersionFactory::createOne(['productModel' => $otherTypeModel]),
        ]);

        $page = $this->repository()->findCatalogPage(
            1,
            10,
            ArticleSorting::ListedAtDesc,
            $productType->getId(),
            $manufacturer->getId(),
            $productModel->getId(),
        );

        self::assertSame([$hits->getId()->toRfc4122()], $this->ids($page->items));

        $none = $this->repository()->findCatalogPage(
            1,
            10,
            ArticleSorting::ListedAtDesc,
            $productType->getId(),
            $otherTypeModel->getManufacturer()->getId(),
            $otherTypeModel->getId(),
        );
        self::assertSame([], $none->items);
    }

    public function testCatalogPageSortsByPriceAscendingAndDescending(): void
    {
        $medium = ArticleFactory::createOne(['price' => 500]);
        $expensive = ArticleFactory::createOne(['price' => 900]);
        $cheap = ArticleFactory::createOne(['price' => 100]);
        $repository = $this->repository();

        self::assertSame(
            [$cheap->getId()->toRfc4122(), $medium->getId()->toRfc4122(), $expensive->getId()->toRfc4122()],
            $this->ids($repository->findCatalogPage(1, 10, ArticleSorting::PriceAsc)->items),
        );
        self::assertSame(
            [$expensive->getId()->toRfc4122(), $medium->getId()->toRfc4122(), $cheap->getId()->toRfc4122()],
            $this->ids($repository->findCatalogPage(1, 10, ArticleSorting::PriceDesc)->items),
        );
    }

    public function testCatalogPageSortsNewestFirstByDefault(): void
    {
        $oldArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-01-01')]);
        $newArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-03-01')]);

        $page = $this->repository()->findCatalogPage(1, 10, ArticleSorting::ListedAtDesc);

        self::assertSame(
            [$newArticle->getId()->toRfc4122(), $oldArticle->getId()->toRfc4122()],
            $this->ids($page->items),
        );
    }

    public function testSamePriceIsSortedStablyById(): void
    {
        $articles = ArticleFactory::createMany(4, ['price' => 700]);
        $ids = $this->ids($articles);
        sort($ids);
        $repository = $this->repository();

        self::assertSame($ids, $this->ids($repository->findCatalogPage(1, 10, ArticleSorting::PriceAsc)->items));
        self::assertSame(
            array_reverse($ids),
            $this->ids($repository->findCatalogPage(1, 10, ArticleSorting::PriceDesc)->items),
        );
    }

    public function testCatalogPageLoadsMasterDataWithoutLazyLoading(): void
    {
        $productAttribute = ProductAttributeFactory::createOne();
        ArticleFactory::new()->withAttributeValue($productAttribute, 'x')->create();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $page = $this->repository()->findCatalogPage(1, 10, ArticleSorting::ListedAtDesc);

        $article = $page->items[0];
        $references = [
            $article->getProductVersion(),
            $article->getColor(),
            $article->getProductModel(),
            $article->getManufacturer(),
            $article->getProductType(),
        ];
        foreach ($references as $object) {
            self::assertFalse((new \ReflectionClass($object))->isUninitializedLazyObject($object));
        }
        $values = $article->getAttributeValues();
        self::assertInstanceOf(PersistentCollection::class, $values);
        self::assertTrue($values->isInitialized());
        $e = $values->first()?->getProductAttribute();
        self::assertNotNull($e);
        self::assertFalse((new \ReflectionClass($e))->isUninitializedLazyObject($e));
    }

    public function testFindActiveWithDetailsReturnsSoldArticle(): void
    {
        $sold = ArticleFactory::new()->sold()->create();

        self::assertNotNull($this->repository()->findActiveWithDetails($sold->getId()));
    }

    public function testFindByIdsAlsoReturnsDeletedArticlesIndexedById(): void
    {
        $active = ArticleFactory::createOne();
        $deleted = ArticleFactory::new()->deleted()->create();
        ArticleFactory::createOne();

        $found = $this->repository()->findByIds([$active->getId(), $deleted->getId(), Uuid::v7()]);

        self::assertSame(
            [$active->getId()->toRfc4122(), $deleted->getId()->toRfc4122()],
            array_keys($found),
        );
        self::assertSame($deleted, $found[$deleted->getId()->toRfc4122()]);
        self::assertSame([], $this->repository()->findByIds([]));
    }

    private function repository(): ArticleRepository
    {
        $repository = self::getContainer()->get(ArticleRepository::class);
        self::assertInstanceOf(ArticleRepository::class, $repository);

        return $repository;
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<string>
     */
    private function ids(array $articles): array
    {
        return array_map(static fn (Article $w): string => $w->getId()->toRfc4122(), $articles);
    }
}
