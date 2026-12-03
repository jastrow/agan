<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Article\ArticleCondition;
use App\Entity\Article;
use App\Entity\ProductAttributeValue;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ArticlePersistenceTest extends KernelTestCase
{
    public function testSampleArticleIsFullyReadableFromDb(): void
    {
        $article = $this->sampleArticle();
        $id = $article->getId();
        $em = $this->em();
        $em->clear();

        $loaded = $em->find(Article::class, $id);

        self::assertInstanceOf(Article::class, $loaded);
        self::assertSame('Smartphone', $loaded->getProductType()->getName());
        self::assertSame('Apple', $loaded->getManufacturer()->getName());
        self::assertSame('iPhone', $loaded->getProductModel()->getName());
        self::assertSame('13 pro max', $loaded->getProductVersion()->getName());
        self::assertSame('Obsidian', $loaded->getColor()->getName());
        self::assertSame(ArticleCondition::VeryGood, $loaded->getCondition());
        self::assertSame(89900, $loaded->getPrice());
        self::assertSame('Wie neu, mit Originalverpackung.', $loaded->getDescription());
        self::assertNull($loaded->getReservedUntil());
        self::assertNull($loaded->getReservedBy());
        self::assertFalse($loaded->isSold());
        self::assertCount(1, $loaded->getAttributeValues());
        $value = $loaded->getAttributeValues()->first();
        self::assertInstanceOf(ProductAttributeValue::class, $value);
        self::assertSame('Speicher', $value->getProductAttribute()->getName());
        self::assertSame('GB', $value->getProductAttribute()->getUnit());
        self::assertSame(256, $value->getValue());
    }

    public function testTwoArticlesReferenceSameMasterDataRecords(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $color = ColorFactory::createOne();
        $a = ArticleFactory::createOne(['productVersion' => $productVersion, 'color' => $color]);
        $b = ArticleFactory::createOne(['productVersion' => $productVersion, 'color' => $color]);
        $em = $this->em();
        $em->clear();

        $a = $em->find(Article::class, $a->getId());
        $b = $em->find(Article::class, $b->getId());

        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertSame($a->getProductVersion(), $b->getProductVersion());
        self::assertSame($a->getColor(), $b->getColor());
        self::assertSame($a->getManufacturer(), $b->getManufacturer());
        self::assertSame($a->getProductType(), $b->getProductType());
    }

    public function testNameChangeAffectsAllArticles(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $a = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $b = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $em = $this->em();

        $productVersion->getProductModel()->getManufacturer()->rename('Neuer Hersteller');
        $productVersion->getProductModel()->getProductType()->rename('Neuer Typ');
        $em->flush();
        $em->clear();

        foreach ([$a, $b] as $oldArticle) {
            $article = $em->find(Article::class, $oldArticle->getId());
            self::assertNotNull($article);
            self::assertSame('Neuer Hersteller', $article->getManufacturer()->getName());
            self::assertSame('Neuer Typ', $article->getProductType()->getName());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function requiredColumns(): iterable
    {
        $columns = [
            'product_version_id',
            'color_id',
            'price',
            'condition',
            'description',
            'listed_at',
            'updated_at',
        ];
        foreach ($columns as $column) {
            yield $column => [$column];
        }
    }

    #[DataProvider('requiredColumns')]
    public function testMissingRequiredReferenceOrPriceFailsInDb(string $missingColumn): void
    {
        $row = $this->copiedRow(ArticleFactory::createOne());
        unset($row[$missingColumn]);

        $this->expectException(NotNullConstraintViolationException::class);
        $this->em()->getConnection()->insert('article', $row);
    }

    public function testSecondAttributeValuePerArticleFailsInDb(): void
    {
        $article = $this->sampleArticle();
        $value = $article->getAttributeValues()->first();
        self::assertInstanceOf(ProductAttributeValue::class, $value);
        $connection = $this->em()->getConnection();
        $row = $connection->fetchAssociative(
            'SELECT * FROM product_attribute_value WHERE id = ?',
            [$value->getId()->toRfc4122()],
        );
        self::assertIsArray($row);
        $row['id'] = '0198a000-0000-7000-8000-000000000001';

        $this->expectException(UniqueConstraintViolationException::class);
        $connection->insert('product_attribute_value', $row);
    }

    public function testExistingArticleWithDeletedMasterDataStaysReadable(): void
    {
        $article = $this->sampleArticle();
        $id = $article->getId();
        $now = new \DateTimeImmutable('2026-05-01');
        $article->getProductVersion()->markDeleted($now);
        $article->getColor()->markDeleted($now);
        $article->getProductModel()->markDeleted($now);
        $article->getManufacturer()->markDeleted($now);
        $article->getProductType()->markDeleted($now);
        $this->firstValue($article)->getProductAttribute()->markDeleted($now);
        $em = $this->em();
        $em->flush();
        $em->clear();

        $loaded = $em->find(Article::class, $id);

        self::assertNotNull($loaded);
        self::assertSame('Apple', $loaded->getManufacturer()->getName());
        self::assertTrue($loaded->getColor()->isDeleted());
        self::assertSame(256, $this->firstValue($loaded)->getValue());
    }

    public function testUpdatingValueInOneFlushDoesNotViolateUnique(): void
    {
        $article = $this->sampleArticle();
        $productAttribute = $this->firstValue($article)->getProductAttribute();
        $em = $this->em();

        $article->setAttributeValue($productAttribute, 512, new \DateTimeImmutable('2026-05-01'));
        $em->flush();
        $id = $article->getId();
        $em->clear();

        $loaded = $em->find(Article::class, $id);
        self::assertNotNull($loaded);
        self::assertCount(1, $loaded->getAttributeValues());
        self::assertSame(512, $this->firstValue($loaded)->getValue());
        self::assertSame(2, $loaded->getRevision());
    }

    private function sampleArticle(): Article
    {
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $storage = ProductAttributeFactory::new()->integer('GB')->required()
            ->create(['productType' => $productType, 'name' => 'Speicher']);
        $productModel = ProductModelFactory::createOne([
            'productType' => $productType,
            'manufacturer' => ManufacturerFactory::createOne(['name' => 'Apple']),
            'name' => 'iPhone',
        ]);

        return ArticleFactory::new()
            ->withAttributeValue($storage, 256)
            ->create([
                'productVersion' => ProductVersionFactory::createOne([
                    'productModel' => $productModel,
                    'name' => '13 pro max',
                ]),
                'color' => ColorFactory::createOne(['name' => 'Obsidian']),
                'condition' => ArticleCondition::VeryGood,
                'price' => 89900,
                'description' => 'Wie neu, mit Originalverpackung.',
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function copiedRow(Article $article): array
    {
        $connection = $this->em()->getConnection();
        $row = $connection->fetchAssociative('SELECT * FROM article WHERE id = ?', [$article->getId()->toRfc4122()]);
        self::assertIsArray($row);
        $row['id'] = '0198a000-0000-7000-8000-000000000002';
        foreach ($row as $column => $value) {
            if (\is_bool($value)) {
                $row[$column] = $value ? 'true' : 'false';
            }
        }

        return $row;
    }

    private function firstValue(Article $article): ProductAttributeValue
    {
        $value = $article->getAttributeValues()->first();
        self::assertInstanceOf(ProductAttributeValue::class, $value);

        return $value;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
