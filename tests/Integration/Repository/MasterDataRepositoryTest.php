<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\MasterDataItem;
use App\Repository\ActiveFindable;
use App\Repository\ColorRepository;
use App\Repository\ManufacturerRepository;
use App\Repository\ProductAttributeRepository;
use App\Repository\ProductModelRepository;
use App\Repository\ProductTypeRepository;
use App\Repository\ProductVersionRepository;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

use function Zenstruck\Foundry\Persistence\save;

final class MasterDataRepositoryTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{class-string<PersistentObjectFactory<covariant object>>, class-string}>
     */
    public static function resources(): iterable
    {
        yield 'manufacturer' => [ManufacturerFactory::class, ManufacturerRepository::class];
        yield 'product type' => [ProductTypeFactory::class, ProductTypeRepository::class];
        yield 'color' => [ColorFactory::class, ColorRepository::class];
        yield 'model' => [ProductModelFactory::class, ProductModelRepository::class];
        yield 'version' => [ProductVersionFactory::class, ProductVersionRepository::class];
        yield 'attribute' => [ProductAttributeFactory::class, ProductAttributeRepository::class];
    }

    /**
     * @return iterable<string, array{class-string<PersistentObjectFactory<covariant object>>, string, list<string>}>
     */
    public static function references(): iterable
    {
        yield 'model' => [
            ProductModelFactory::class,
            ProductModelRepository::class,
            ['getManufacturer', 'getProductType'],
        ];
        yield 'version' => [ProductVersionFactory::class, ProductVersionRepository::class, ['getProductModel']];
        yield 'attribute' => [ProductAttributeFactory::class, ProductAttributeRepository::class, ['getProductType']];
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     * @param list<string>                                            $getter
     */
    #[DataProvider('references')]
    public function testListLoadsReferencesWithoutLazyLoading(
        string $factory,
        string $repositoryClass,
        array $getter,
    ): void {
        $factory::createOne(['name' => 'A']);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();

        $page = $this->repository($repositoryClass)->findPage(1, 20, false);

        self::assertCount(1, $page->items);
        foreach ($getter as $method) {
            $reference = $page->items[0]->{$method}();
            self::assertIsObject($reference);
            self::assertFalse($em->isUninitializedObject($reference), $method . ' wurde nicht per Fetch-Join geladen.');
        }
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('resources')]
    public function testFindPageReturnsOnlyActiveSortedByName(string $factory, string $repositoryClass): void
    {
        $factory::createOne(['name' => 'Zeta']);
        $factory::createOne(['name' => 'Alpha']);
        $factory::new()->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Beta']);

        $page = $this->repository($repositoryClass)->findPage(1, 20, false);

        self::assertSame(['Alpha', 'Zeta'], $this->names($page->items));
        self::assertSame(2, $page->total);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('resources')]
    public function testFindPageDeletedReturnsOnlyDeleted(string $factory, string $repositoryClass): void
    {
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $page = $this->repository($repositoryClass)->findPage(1, 20, true);

        self::assertSame(['Weg'], $this->names($page->items));
        self::assertSame(1, $page->total);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('resources')]
    public function testFindPageReturnsTotalIndependentOfLimit(string $factory, string $repositoryClass): void
    {
        foreach (['A', 'B', 'C'] as $name) {
            $factory::createOne(['name' => $name]);
        }

        $repository = $this->repository($repositoryClass);
        $first = $repository->findPage(1, 2, false);
        $second = $repository->findPage(2, 2, false);

        self::assertSame(['A', 'B'], $this->names($first->items));
        self::assertSame(['C'], $this->names($second->items));
        self::assertSame(3, $first->total);
        self::assertSame(3, $second->total);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('resources')]
    public function testFindActiveIgnoresDeleted(string $factory, string $repositoryClass): void
    {
        $active = $factory::createOne(['name' => 'Aktiv']);
        $deleted = $factory::new()
            ->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])
            ->create(['name' => 'Weg']);
        self::assertInstanceOf(MasterDataItem::class, $active);
        self::assertInstanceOf(MasterDataItem::class, $deleted);

        $repository = $this->repository($repositoryClass);

        self::assertSame(
            $active->getId()->toRfc4122(),
            $repository->findActive($active->getId())?->getId()->toRfc4122(),
        );
        self::assertNull($repository->findActive($deleted->getId()));
    }

    public function testModelCatalogPageFiltersByManufacturerAndProductTypeCombined(): void
    {
        $mf1 = ManufacturerFactory::createOne(['name' => 'MF1']);
        $mf2 = ManufacturerFactory::createOne(['name' => 'MF2']);
        $pt1 = ProductTypeFactory::createOne(['name' => 'PT1']);
        $pt2 = ProductTypeFactory::createOne(['name' => 'PT2']);
        ProductModelFactory::createOne(['name' => 'Treffer', 'manufacturer' => $mf1, 'productType' => $pt1]);
        ProductModelFactory::createOne(['name' => 'OtherProductType', 'manufacturer' => $mf1, 'productType' => $pt2]);
        ProductModelFactory::createOne(['name' => 'OtherManufacturer', 'manufacturer' => $mf2, 'productType' => $pt1]);
        $repository = $this->productModelRepository();

        $byManufacturer = $repository->findCatalogPage(1, 20, $mf1->getId(), null);
        self::assertSame(['OtherProductType', 'Treffer'], $this->names($byManufacturer->items));
        $byProductType = $repository->findCatalogPage(1, 20, null, $pt1->getId());
        self::assertSame(['OtherManufacturer', 'Treffer'], $this->names($byProductType->items));
        $page = $repository->findCatalogPage(1, 20, $mf1->getId(), $pt1->getId());
        self::assertSame(['Treffer'], $this->names($page->items));
        self::assertSame(1, $page->total);
        self::assertSame(3, $repository->findCatalogPage(1, 20, null, null)->total);
    }

    public function testModelCatalogPageKeepsActiveModelOfDeletedManufacturer(): void
    {
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Weg']);
        ProductModelFactory::createOne(['name' => 'Aktiv', 'manufacturer' => $manufacturer]);
        $manufacturer->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($manufacturer);

        $page = $this->productModelRepository()->findCatalogPage(1, 20, $manufacturer->getId(), null);

        self::assertSame(['Aktiv'], $this->names($page->items));
    }

    public function testModelCatalogPageOmitsDeletedModelAndSortsByName(): void
    {
        ProductModelFactory::createOne(['name' => 'Zeta']);
        ProductModelFactory::createOne(['name' => 'Alpha']);
        ProductModelFactory::new()->deleted()->create(['name' => 'Beta']);

        $page = $this->productModelRepository()->findCatalogPage(1, 20, null, null);

        self::assertSame(['Alpha', 'Zeta'], $this->names($page->items));
        self::assertSame(2, $page->total);
    }

    public function testVersionCatalogPageFiltersByModel(): void
    {
        $m1 = ProductModelFactory::createOne(['name' => 'M1']);
        $m2 = ProductModelFactory::createOne(['name' => 'M2']);
        ProductVersionFactory::createOne(['name' => 'B', 'productModel' => $m1]);
        ProductVersionFactory::createOne(['name' => 'A', 'productModel' => $m1]);
        ProductVersionFactory::createOne(['name' => 'C', 'productModel' => $m2]);
        $repository = $this->versionRepository();

        self::assertSame(['A', 'B'], $this->names($repository->findCatalogPage(1, 20, $m1->getId())->items));
        self::assertSame(3, $repository->findCatalogPage(1, 20, null)->total);
    }

    public function testVersionCatalogPageKeepsActiveVersionOfDeletedModel(): void
    {
        $productModel = ProductModelFactory::createOne(['name' => 'Weg']);
        ProductVersionFactory::createOne(['name' => 'Aktiv', 'productModel' => $productModel]);
        $productModel->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($productModel);

        $page = $this->versionRepository()->findCatalogPage(1, 20, $productModel->getId());

        self::assertSame(['Aktiv'], $this->names($page->items));
    }

    public function testFindAllActiveColorsReturnsAllNonDeletedSortedByName(): void
    {
        ColorFactory::createOne(['name' => 'Rot']);
        ColorFactory::createOne(['name' => 'Blau']);
        ColorFactory::new()->deleted()->create(['name' => 'Gruen']);
        $repository = $this->repository(ColorRepository::class);
        self::assertInstanceOf(ColorRepository::class, $repository);

        self::assertSame(['Blau', 'Rot'], $this->names($repository->findAllActive()));
    }

    public function testFindOptionsOnlyActiveChainSortedWithoutLazyLoading(): void
    {
        $apple = ManufacturerFactory::createOne(['name' => 'Apple']);
        $acer = ManufacturerFactory::createOne(['name' => 'Acer']);
        $phone = ProductModelFactory::createOne(['name' => 'Phone', 'manufacturer' => $apple]);
        $aspire = ProductModelFactory::createOne(['name' => 'Aspire', 'manufacturer' => $acer]);
        ProductVersionFactory::createOne(['name' => 'Pro', 'productModel' => $phone]);
        ProductVersionFactory::createOne(['name' => 'Air', 'productModel' => $phone]);
        ProductVersionFactory::createOne(['name' => 'Eins', 'productModel' => $aspire]);
        ProductVersionFactory::new()->deleted()->create(['name' => 'Weg', 'productModel' => $phone]);
        $deletedProductModel = ProductModelFactory::createOne();
        ProductVersionFactory::createOne(['name' => 'DeletedModel', 'productModel' => $deletedProductModel]);
        $deletedManufacturer = ManufacturerFactory::createOne();
        ProductVersionFactory::createOne([
            'name' => 'DeletedManufacturer',
            'productModel' => ProductModelFactory::createOne(['manufacturer' => $deletedManufacturer]),
        ]);
        $deletedProductModel->markDeleted(new \DateTimeImmutable('2026-01-01'));
        $deletedManufacturer->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($deletedProductModel);
        save($deletedManufacturer);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();

        $options = $this->versionRepository()->findOptions();

        self::assertSame(['Eins', 'Air', 'Pro'], $this->names($options));
        foreach ($options as $productVersion) {
            $productModel = $productVersion->getProductModel();
            self::assertFalse($em->isUninitializedObject($productModel));
            self::assertFalse($em->isUninitializedObject($productModel->getManufacturer()));
            self::assertFalse($em->isUninitializedObject($productModel->getProductType()));
        }
    }

    private function productModelRepository(): ProductModelRepository
    {
        $repository = self::getContainer()->get(ProductModelRepository::class);
        self::assertInstanceOf(ProductModelRepository::class, $repository);

        return $repository;
    }

    private function versionRepository(): ProductVersionRepository
    {
        $repository = self::getContainer()->get(ProductVersionRepository::class);
        self::assertInstanceOf(ProductVersionRepository::class, $repository);

        return $repository;
    }

    /**
     * @param class-string $repositoryClass
     *
     * @return ManufacturerRepository|ProductTypeRepository|ColorRepository
     *     |ProductModelRepository|ProductVersionRepository|ProductAttributeRepository
     */
    private function repository(string $repositoryClass): ActiveFindable
    {
        $repository = self::getContainer()->get($repositoryClass);
        self::assertInstanceOf(ActiveFindable::class, $repository);
        self::assertTrue(
            $repository instanceof ManufacturerRepository
            || $repository instanceof ProductTypeRepository
            || $repository instanceof ColorRepository
            || $repository instanceof ProductModelRepository
            || $repository instanceof ProductVersionRepository
            || $repository instanceof ProductAttributeRepository,
        );

        return $repository;
    }

    /**
     * @param list<MasterDataItem> $items
     *
     * @return list<string>
     */
    private function names(array $items): array
    {
        return array_map(static fn (MasterDataItem $s): string => $s->getName(), $items);
    }
}
