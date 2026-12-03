<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\ArticleTestData;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class ShopDetailTest extends WebTestCase
{
    public function testDetailShowsAllDetailsPubliclyWithoutCookie(): void
    {
        $client = static::createClient();
        $data = ArticleTestData::smartphone();
        $article = ArticleFactory::new()
            ->withAttributeValue($data->storage, 256)
            ->create([
                'productVersion' => $data->productVersion,
                'price' => 99900,
                'description' => 'Kaum benutzt, mit Hülle.',
            ]);

        $client->request('GET', '/articles/' . $article->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $client->getResponse()->headers->getCookies());
        self::assertSelectorExists('#article-detail');
        $text = $client->getCrawler()->filter('#article-detail')->text();
        $expected = [
            'Samsung', 'Galaxy', 'S24', $article->getColor()->getName(), 'Gut', 'Speicher: 256 GB', '999,00 €',
            'Kaum benutzt, mit Hülle.',
        ];
        foreach ($expected as $part) {
            self::assertStringContainsString($part, $text);
        }
        self::assertSelectorExists(
            '#article-detail form[action="/cart/add/' . $article->getId()->toRfc4122() . '"]',
        );
    }

    public function testDetailShowsReservedWhenReserved(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('+1 hour'))->create();

        $client->request('GET', '/articles/' . $article->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('#article-detail', 'reserviert');
    }

    public function testAttributeValueWithoutUnit(): void
    {
        $client = static::createClient();
        $data = ArticleTestData::smartphone();
        $article = ArticleFactory::new()
            ->withAttributeValue($data->note, 'Mit Originalverpackung')
            ->create(['productVersion' => $data->productVersion]);

        $client->request('GET', '/articles/' . $article->getId()->toRfc4122());

        self::assertSelectorTextContains('#article-detail', 'Hinweis: Mit Originalverpackung');
        self::assertSelectorExists('#article-detail ul.list-unstyled li');
    }

    public function testSoldArticle404(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::new()->sold()->create();

        $client->request('GET', '/articles/' . $article->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletedArticle404(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::new()->deleted()->create();

        $client->request('GET', '/articles/' . $article->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownArticle404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/articles/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testNoUuid404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/articles/abc');

        self::assertResponseStatusCodeSame(404);
    }
}
