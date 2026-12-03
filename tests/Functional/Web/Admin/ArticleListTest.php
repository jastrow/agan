<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\AdminWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class ArticleListTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use ClockSensitiveTrait;
    use Factories;

    public function testDefaultShowsOnlyActiveArticlesWithFields(): void
    {
        $client = $this->admin();
        $productVersion = ProductVersionFactory::createOne([
            'name' => 'S24',
            'productModel' => ProductModelFactory::createOne([
                'name' => 'Galaxy',
                'manufacturer' => ManufacturerFactory::createOne(['name' => 'Samsung']),
            ]),
        ]);
        ArticleFactory::createOne([
            'productVersion' => $productVersion,
            'color' => ColorFactory::createOne(['name' => 'Schwarz']),
            'price' => 123456,
        ]);
        ArticleFactory::new()->deleted()->create(['description' => 'weg']);

        $crawler = $client->request('GET', '/admin/articles');

        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $crawler->filter('table tbody tr'));
        $row = $crawler->filter('table tbody tr')->text();
        foreach (['Samsung', 'Galaxy', 'S24', 'Schwarz', 'Gut', '1.234,56 €'] as $part) {
            self::assertStringContainsString($part, $row);
        }
        self::assertSelectorExists('a[href="/admin/articles/new"]');
    }

    public function testOnlyDeletedWithSwitch(): void
    {
        $client = $this->admin();
        ArticleFactory::createOne();
        ArticleFactory::new()->deleted()->create();

        $crawler = $client->request('GET', '/admin/articles?deleted=1');

        self::assertCount(1, $crawler->filter('table tbody tr'));
        self::assertSelectorTextContains('table tbody tr', 'Gelöscht');
        self::assertSelectorExists('a[href="/admin/articles"]');

        $client->request('GET', '/admin/articles');
        self::assertSelectorExists('a[href="/admin/articles?deleted=1"]');
    }

    public function testStatusSoldReservedDeleted(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        ArticleFactory::createOne(['description' => 'frei']);
        ArticleFactory::new()->sold()->create();
        ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 10:30:00'))->create();

        $crawler = $client->request('GET', '/admin/articles');

        self::assertCount(3, $crawler->filter('table tbody tr'));
        self::assertCount(1, $crawler->filter('.badge:contains("Verkauft")'));
        self::assertCount(1, $crawler->filter('.badge:contains("Reserviert")'));
    }

    public function testRowsOfDeletedAndSoldWithoutActions(): void
    {
        $client = $this->admin();
        ArticleFactory::new()->sold()->create();

        $crawler = $client->request('GET', '/admin/articles');
        self::assertCount(1, $crawler->filter('table tbody tr'));
        self::assertCount(0, $crawler->filter('table tbody tr a[href$="/edit"]'));
        self::assertCount(0, $crawler->filter('table tbody tr form'));
        self::assertCount(0, $crawler->filter('.modal'));

        $crawler = $client->request('GET', '/admin/articles?deleted=1');
        self::assertCount(0, $crawler->filter('table tbody tr a[href$="/edit"]'));
    }

    public function testFreeArticleHasEditLinkAndDeleteModalWithToken(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();
        $id = $article->getId()->toRfc4122();

        $crawler = $client->request('GET', '/admin/articles');

        self::assertSelectorExists(sprintf('a[href="/admin/articles/%s/edit"]', $id));
        $form = $crawler->filter(sprintf('#delete-%s form', $id));
        self::assertCount(1, $form);
        self::assertSame(sprintf('/admin/articles/%s/delete', $id), $form->attr('action'));
        self::assertSame('post', strtolower((string) $form->attr('method')));
        self::assertNotSame('', (string) $form->filter('input[name="_csrf_token"]')->attr('value'));
    }

    public function testDeleteButtonTargetsExistingModal(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();
        $id = $article->getId()->toRfc4122();

        $crawler = $client->request('GET', '/admin/articles');

        $target = $crawler->filter('button[data-bs-toggle="modal"]')->attr('data-bs-target');
        self::assertSame('#delete-' . $id, $target);
        self::assertSelectorExists($target);
        self::assertSelectorExists(sprintf('%s[aria-labelledby="delete-title-%s"]', $target, $id));
        self::assertSelectorExists('#delete-title-' . $id);
    }

    public function testPagination(): void
    {
        $client = $this->admin();
        ArticleFactory::createMany(21);

        $crawler = $client->request('GET', '/admin/articles');
        self::assertCount(20, $crawler->filter('table tbody tr'));
        self::assertSelectorExists('.pagination a[href="/admin/articles?page=2"]');

        $crawler = $client->request('GET', '/admin/articles?page=2');
        self::assertCount(1, $crawler->filter('table tbody tr'));
    }

    public function testPaginationKeepsDeletedFilter(): void
    {
        $client = $this->admin();
        ArticleFactory::new()->deleted()->many(21)->create();

        $client->request('GET', '/admin/articles?deleted=1');

        self::assertSelectorExists('.pagination a[href="/admin/articles?deleted=1&page=2"]');
    }

    public function testNoArticlesShowsNotice(): void
    {
        $client = $this->admin();
        $client->request('GET', '/admin/articles');

        self::assertSelectorTextContains('main', 'Keine Waren');
    }

    private function admin(): KernelBrowser
    {
        $client = self::createClient();
        $this->adminLogin($client);

        return $client;
    }
}
