<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Entity\Article;
use App\Entity\ProductAttribute;
use App\Entity\ProductType;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ArticleValidationTest extends KernelTestCase
{
    public function testPriceZeroIsPersistable(): void
    {
        self::assertCount(0, $this->violationsOf(ArticleFactory::new()->withoutPersisting()->create(['price' => 0])));
    }

    public function testNegativePriceNotPersistable(): void
    {
        $violationList = $this->violationsOf(ArticleFactory::new()->withoutPersisting()->create(['price' => -1]));

        self::assertSame(['price'], $this->paths($violationList));
    }

    public function testEmptyDescriptionNotPersistable(): void
    {
        $violationList = $this->violationsOf(
            ArticleFactory::new()->withoutPersisting()->create(['description' => '  ']),
        );

        self::assertSame(['description'], $this->paths($violationList));
    }

    public function testRequiredAttributeWithoutValueNotPersistable(): void
    {
        $productType = ProductTypeFactory::createOne();
        $required = ProductAttributeFactory::new()->required()->create([
            'productType' => $productType,
            'name' => 'Speicher',
        ]);
        $article = $this->articleOf($productType);

        self::assertSame(['eigenschaftswerte'], $this->paths($this->violationsOf($article)));

        $article->setAttributeValue($required, 'viel', new \DateTimeImmutable());
        self::assertCount(0, $this->violationsOf($article));
    }

    public function testDeletedRequiredAttributeIsNoLongerRequired(): void
    {
        $productType = ProductTypeFactory::createOne();
        ProductAttributeFactory::new()->required()->deleted()->create(['productType' => $productType]);

        self::assertCount(0, $this->violationsOf($this->articleOf($productType)));
    }

    public function testWrongDataTypeNotPersistable(): void
    {
        $productType = ProductTypeFactory::createOne();
        $integer = ProductAttributeFactory::new()->integer('GB')->create(['productType' => $productType]);
        $text = ProductAttributeFactory::createOne(['productType' => $productType]);

        $article = $this->articleOf($productType);
        $article->setAttributeValue($integer, 'viel', new \DateTimeImmutable());
        self::assertCount(1, $this->violationsOf($article));

        $article = $this->articleOf($productType);
        $article->setAttributeValue($text, 42, new \DateTimeImmutable());
        self::assertCount(1, $this->violationsOf($article));

        $article = $this->articleOf($productType);
        $article->setAttributeValue($integer, 42, new \DateTimeImmutable());
        $article->setAttributeValue($text, 'ok', new \DateTimeImmutable());
        self::assertCount(0, $this->violationsOf($article));
    }

    public function testAttributeOfOtherProductTypeNotPersistable(): void
    {
        $otherAttribute = ProductAttributeFactory::createOne();
        $article = $this->articleOf(ProductTypeFactory::createOne());
        $article->setAttributeValue($otherAttribute, 'x', new \DateTimeImmutable());

        self::assertCount(1, $this->violationsOf($article));
    }

    public function testPriceAboveMaximumIsInvalid(): void
    {
        $ok = ArticleFactory::new()->withoutPersisting()->create(['price' => Article::PRICE_MAX]);
        self::assertCount(0, $this->violationsOf($ok));

        $tooExpensive = ArticleFactory::new()->withoutPersisting()->create(['price' => Article::PRICE_MAX + 1]);
        self::assertSame(['price'], $this->paths($this->violationsOf($tooExpensive)));
    }

    public function testIntegerValueOutsideInt32IsInvalid(): void
    {
        $productType = ProductTypeFactory::createOne();
        $integer = ProductAttributeFactory::new()->integer()->create(['productType' => $productType]);

        foreach ([2147483648, -2147483649] as $value) {
            $article = $this->articleOf($productType);
            $article->setAttributeValue($integer, $value, new \DateTimeImmutable());
            self::assertCount(1, $this->violationsOf($article), (string) $value);
        }

        foreach ([2147483647, -2147483648] as $value) {
            $article = $this->articleOf($productType);
            $article->setAttributeValue($integer, $value, new \DateTimeImmutable());
            self::assertCount(0, $this->violationsOf($article), (string) $value);
        }
    }

    public function testEmptyTextValueDoesNotSatisfyRequired(): void
    {
        $productType = ProductTypeFactory::createOne();
        $text = ProductAttributeFactory::new()->required()->create(['productType' => $productType]);

        foreach (['', '   '] as $value) {
            $article = $this->articleOf($productType);
            $article->setAttributeValue($text, $value, new \DateTimeImmutable());
            self::assertNotCount(0, $this->violationsOf($article), "'{$value}'");
        }
    }

    private function articleOf(ProductType $productType): Article
    {
        $productModel = ProductModelFactory::createOne(['productType' => $productType]);
        $productVersion = ProductVersionFactory::createOne(['productModel' => $productModel]);

        return ArticleFactory::new()->withoutPersisting()->create(['productVersion' => $productVersion]);
    }

    private function violationsOf(Article $article): ConstraintViolationListInterface
    {
        return self::getContainer()->get(ValidatorInterface::class)->validate($article);
    }

    /**
     * @return list<string>
     */
    private function paths(ConstraintViolationListInterface $violationList): array
    {
        $paths = [];
        foreach ($violationList as $singleViolation) {
            $paths[] = $singleViolation->getPropertyPath();
        }

        return $paths;
    }
}
