<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Article\ProductAttributeDataType;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\ProductAttribute;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class MasterDataPersistenceTest extends KernelTestCase
{
    /**
     * Each record creates a stock entry and returns a duplicate that has not been saved yet.
     *
     * @return iterable<string, array{\Closure(): object}>
     */
    public static function duplicates(): iterable
    {
        yield 'Product type' => [static function (): object {
            ProductTypeFactory::createOne(['name' => 'Laptop']);

            return new ProductType('Laptop');
        }];
        yield 'Product type (existing deleted)' => [static function (): object {
            ProductTypeFactory::new()->deleted()->create(['name' => 'Laptop']);

            return new ProductType(' Laptop ');
        }];
        yield 'Manufacturer' => [static function (): object {
            ManufacturerFactory::createOne(['name' => 'Dell']);

            return new Manufacturer('Dell');
        }];
        yield 'Model' => [static function (): object {
            $productModel = ProductModelFactory::createOne(['name' => 'XPS 13']);

            return new ProductModel($productModel->getManufacturer(), $productModel->getProductType(), 'XPS 13');
        }];
        yield 'Version' => [static function (): object {
            $productVersion = ProductVersionFactory::createOne(['name' => '512 GB']);

            return new ProductVersion($productVersion->getProductModel(), '512 GB');
        }];
        yield 'Color' => [static function (): object {
            ColorFactory::createOne(['name' => 'Schwarz']);

            return new Color('Schwarz');
        }];
        yield 'Attribute' => [static function (): object {
            $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);

            return new ProductAttribute(
                $productAttribute->getProductType(),
                'Speicher',
                ProductAttributeDataType::Text,
            );
        }];
    }

    /**
     * @param \Closure(): object $createDuplicate
     */
    #[DataProvider('duplicates')]
    public function testDuplicateNameInContextIsRejectedByValidator(\Closure $createDuplicate): void
    {
        self::bootKernel();
        $duplicate = $createDuplicate();

        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($duplicate);

        self::assertCount(1, $violations);
        self::assertSame('name', $violations->get(0)->getPropertyPath());
    }

    /**
     * @param \Closure(): object $createDuplicate
     */
    #[DataProvider('duplicates')]
    public function testDuplicateNameFailsOnDbUniqueConstraint(\Closure $createDuplicate): void
    {
        self::bootKernel();
        $duplicate = $createDuplicate();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $this->expectException(UniqueConstraintViolationException::class);

        $entityManager->persist($duplicate);
        $entityManager->flush();
    }

    public function testSameNameInOtherContextIsAllowed(): void
    {
        self::bootKernel();
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $productModel = ProductModelFactory::createOne(['name' => 'Pro']);
        $otherProductModel = new ProductModel(ManufacturerFactory::createOne(), $productModel->getProductType(), 'Pro');
        $otherModelOtherProductType = new ProductModel(
            $productModel->getManufacturer(),
            ProductTypeFactory::createOne(),
            'Pro',
        );
        $productVersion = ProductVersionFactory::createOne(['name' => '128 GB', 'productModel' => $productModel]);
        $otherVersion = new ProductVersion($otherProductModel, '128 GB');
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);
        $otherProductAttribute = new ProductAttribute(
            ProductTypeFactory::createOne(),
            'Speicher',
            ProductAttributeDataType::Text,
        );

        $newOrder = [$otherProductModel, $otherModelOtherProductType, $otherVersion, $otherProductAttribute];
        foreach ($newOrder as $entity) {
            self::assertCount(0, $validator->validate($entity));
            $entityManager->persist($entity);
        }
        $entityManager->flush();

        self::assertNotSame($productVersion->getId(), $otherVersion->getId());
        self::assertNotSame($productAttribute->getId(), $otherProductAttribute->getId());
    }

    public function testSecondProductTypeLaptopWithOwnAttributesPersistable(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $smartphone = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        ProductAttributeFactory::createOne(['productType' => $smartphone, 'name' => 'Speicher']);

        $laptop = new ProductType('Laptop');
        $entityManager->persist($laptop);
        $entityManager->persist(
            new ProductAttribute($laptop, 'Bildschirmgröße', ProductAttributeDataType::Integer, 'Zoll', true),
        );
        $entityManager->persist(new ProductAttribute($laptop, 'Speicher', ProductAttributeDataType::Integer, 'GB'));
        $entityManager->persist(new ProductModel(
            ManufacturerFactory::createOne(['name' => 'Dell']),
            $laptop,
            'XPS 13',
        ));
        $entityManager->flush();
        $laptopId = $laptop->getId();
        $smartphoneId = $smartphone->getId();
        $entityManager->clear();

        $loadedLaptop = $entityManager->find(ProductType::class, $laptopId);
        $loadedSmartphone = $entityManager->find(ProductType::class, $smartphoneId);
        self::assertInstanceOf(ProductType::class, $loadedLaptop);
        self::assertInstanceOf(ProductType::class, $loadedSmartphone);
        self::assertCount(2, $loadedLaptop->getAttributes());
        self::assertCount(1, $loadedSmartphone->getAttributes());
        $screen = $loadedLaptop->getAttributes()->findFirst(
            static fn (int $key, ProductAttribute $e): bool => $e->getName() === 'Bildschirmgröße',
        );
        self::assertNotNull($screen);
        self::assertSame(ProductAttributeDataType::Integer, $screen->getDataType());
        self::assertSame('Zoll', $screen->getUnit());
        self::assertTrue($screen->isRequired());
    }
}
