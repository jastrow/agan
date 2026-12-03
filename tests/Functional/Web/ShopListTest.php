<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

final class ShopListTest extends WebTestCase
{
    use ClockSensitiveTrait;

    public function testListIsPublicAndShowsArticleWithDetails(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne(['price' => 123456]);
        $id = $article->getId()->toRfc4122();

        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('#article-' . $id);
        self::assertSelectorTextContains('#article-' . $id, $article->getManufacturer()->getName());
        self::assertSelectorTextContains('#article-' . $id, $article->getProductModel()->getName());
        self::assertSelectorTextContains('#article-' . $id, $article->getProductVersion()->getName());
        self::assertSelectorTextContains('#article-' . $id, $article->getColor()->getName());
        self::assertSelectorTextContains('#article-' . $id, $article->getCondition()->label());
        self::assertSelectorTextContains('#article-' . $id, '1.234,56 €');
        self::assertSelectorExists(sprintf('#article-%s a[href="/articles/%s"]', $id, $id));
        self::assertSelectorExists(
            sprintf('#article-%s form[action="/cart/add/%s"][method="post"]', $id, $id),
        );
        self::assertSelectorExists(
            sprintf('#article-%s input[name="_csrf_token"][data-controller="csrf-protection"]', $id),
        );
        self::assertSelectorTextContains('#article-' . $id, 'In den Warenkorb');
    }

    public function testListSetsNoSessionCookie(): void
    {
        $client = static::createClient();
        ArticleFactory::createOne();

        $client->request('GET', '/');

        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    public function testSoldAndDeletedArticlesAreMissing(): void
    {
        $client = static::createClient();
        $visible = ArticleFactory::createOne();
        $sold = ArticleFactory::new()->sold()->create();
        $deleted = ArticleFactory::new()->deleted()->create();

        $client->request('GET', '/');

        self::assertSelectorExists('#article-' . $visible->getId()->toRfc4122());
        self::assertSelectorNotExists('#article-' . $sold->getId()->toRfc4122());
        self::assertSelectorNotExists('#article-' . $deleted->getId()->toRfc4122());
    }

    public function testReservedArticleShowsReserved(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = static::createClient();
        $reserved = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 10:30:00'))->create();
        $free = ArticleFactory::createOne();

        $client->request('GET', '/');

        self::assertSelectorTextContains('#article-' . $reserved->getId()->toRfc4122(), 'reserviert');
        self::assertSelectorTextNotContains('#article-' . $free->getId()->toRfc4122(), 'reserviert');
    }

    public function testEmptyListShowsNotice(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Keine Waren vorhanden.');
    }

    public function testDefaultSortingNewestFirstOrder(): void
    {
        $client = static::createClient();
        $oldArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-01-01 10:00:00')]);
        $newArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-03-01 10:00:00')]);

        $client->request('GET', '/');

        self::assertSame(
            ['article-' . $newArticle->getId()->toRfc4122(), 'article-' . $oldArticle->getId()->toRfc4122()],
            $this->articleIds($client->getCrawler()),
        );
    }

    public function testSortingPriceAscendingAndDescending(): void
    {
        $client = static::createClient();
        $expensive = ArticleFactory::createOne(['price' => 30000]);
        $cheap = ArticleFactory::createOne(['price' => 10000]);
        $medium = ArticleFactory::createOne(['price' => 20000]);

        $client->request('GET', '/?sort=price_asc');
        self::assertSame(
            array_map(static fn ($w): string => 'article-' . $w->getId()->toRfc4122(), [$cheap, $medium, $expensive]),
            $this->articleIds($client->getCrawler()),
        );

        $client->request('GET', '/?sort=price_desc');
        self::assertSame(
            array_map(static fn ($w): string => 'article-' . $w->getId()->toRfc4122(), [$expensive, $medium, $cheap]),
            $this->articleIds($client->getCrawler()),
        );
    }

    public function testInvalidSortingFallsBackToDefault(): void
    {
        $client = static::createClient();
        ArticleFactory::createOne();

        $client->request('GET', '/?sort=quatsch');

        self::assertResponseStatusCodeSame(200);
    }

    public function testSortingLinksWithActiveMarker(): void
    {
        $client = static::createClient();

        $client->request('GET', '/?sort=price_asc');

        self::assertSelectorCount(3, '#shop-sorting a');
        self::assertSelectorExists('#shop-sorting a.active[href*="price_asc"]');
        self::assertSelectorExists('#shop-sorting a[href*="price_desc"]');
        self::assertSelectorTextContains('#shop-sorting', 'Neueste');
    }

    public function testPaginationKeepsSorting(): void
    {
        $client = static::createClient();
        foreach (range(1, 20) as $i) {
            ArticleFactory::createOne(['price' => $i * 1000]);
        }
        $mostExpensive = ArticleFactory::createOne(['price' => 99000]);

        $crawler = $client->request('GET', '/?sort=price_asc');
        self::assertCount(20, $this->articleIds($crawler));
        $link = $crawler->filter('.pagination a.page-link')->reduce(
            static fn ($n): bool => $n->text() === '2',
        )->first();
        self::assertStringContainsString('sort=price_asc', (string) $link->attr('href'));

        $crawler = $client->click($link->link());
        self::assertSame(['article-' . $mostExpensive->getId()->toRfc4122()], $this->articleIds($crawler));
    }

    public function testActiveSortingAndPaginationAreMarkedForScreenReaders(): void
    {
        $client = static::createClient();
        ArticleFactory::createMany(21);

        $client->request('GET', '/?sort=price_asc');

        self::assertSelectorCount(1, '#shop-sorting a[aria-current="page"]');
        self::assertSelectorExists('#shop-sorting a.active[aria-current="page"][href*="price_asc"]');
        self::assertSelectorExists('.pagination .active a[aria-current="page"]');
        self::assertSelectorExists('.pagination .disabled a[aria-disabled="true"][tabindex="-1"]');
    }

    public function testAddToCartButtonNamesTheArticle(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $name = $article->getManufacturer()->getName() . ' ' . $article->getProductModel()->getName() . ' '
            . $article->getProductVersion()->getName() . ' ' . $article->getColor()->getName();

        $client->request('GET', '/');

        self::assertSelectorExists(
            sprintf(
                '#article-%s form button[aria-label="In den Warenkorb: %s"]',
                $article->getId()->toRfc4122(),
                $name,
            ),
        );
    }

    /**
     * @return list<string>
     */
    private function articleIds(Crawler $crawler): array
    {
        return $crawler->filter('[id^="article-"]')->each(
            static fn ($n): string => (string) $n->attr('id'),
        );
    }
}
