<?php

declare(strict_types=1);

namespace App\Tests\Integration\Story;

use App\Article\ArticleCondition;
use App\Entity\Article;
use App\Entity\ProductAttributeValue;
use App\Story\ArticleStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class ArticleStoryTest extends KernelTestCase
{
    use Factories;

    public function testArticleStoryCreatesSampleArticle(): void
    {
        self::bootKernel();
        ArticleStory::load();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $articles = $em->getRepository(Article::class)->findAll();

        self::assertCount(1, $articles);
        $article = $articles[0];
        self::assertSame('Smartphone', $article->getProductType()->getName());
        self::assertSame('Apple', $article->getManufacturer()->getName());
        self::assertSame('iPhone', $article->getProductModel()->getName());
        self::assertSame('13 pro max', $article->getProductVersion()->getName());
        self::assertSame('Obsidian', $article->getColor()->getName());
        self::assertSame(ArticleCondition::VeryGood, $article->getCondition());
        self::assertSame(64900, $article->getPrice());
        self::assertNotSame('', $article->getDescription());
        $value = $article->getAttributeValues()->first();
        self::assertInstanceOf(ProductAttributeValue::class, $value);
        self::assertSame('Speicher', $value->getProductAttribute()->getName());
        self::assertSame(256, $value->getValue());
    }
}
