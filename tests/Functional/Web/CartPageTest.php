<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class CartPageTest extends WebTestCase
{
    use GuestCartTrait;

    public function testEmptyCartShowsNoticeAndShopLinkWithoutSessionCookie(): void
    {
        $client = static::createClient();

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#warenkorb-inhalt', 'Der Warenkorb ist leer.');
        self::assertSelectorExists('#warenkorb-inhalt a[href="/"]');
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    public function testItemsAndSumAreShown(): void
    {
        $client = static::createClient();
        $a = ArticleFactory::createOne(['price' => 10000]);
        $b = ArticleFactory::createOne(['price' => 25050]);
        $this->fillGuestCart($client, [$a, $b]);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#position-' . $a->getId()->toRfc4122());
        self::assertSelectorTextContains('#position-' . $a->getId()->toRfc4122(), $a->getProductVersion()->getName());
        self::assertSelectorTextContains('#position-' . $b->getId()->toRfc4122(), $b->getProductModel()->getName());
        self::assertSelectorTextContains('#warenkorb-summe', '350,50');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '2');
    }

    public function testPriceDeviationShowsCurrentPrice(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne(['price' => 20000]);
        $this->fillGuestCart($client, [$article], [$article->getId()->toRfc4122() => 15000]);

        $client->request('GET', '/warenkorb');

        $item = '#position-' . $article->getId()->toRfc4122();
        self::assertSelectorTextContains($item, 'Aktueller Preis: 200,00');
        self::assertSelectorTextContains($item . ' .fw-bold', '150,00');
        self::assertSelectorTextContains('#warenkorb-summe', '150,00');
    }

    public function testReservedArticleIsReserved(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::new()->reserved()->create();
        $this->fillGuestCart($client, [$article]);

        $client->request('GET', '/warenkorb');

        self::assertSelectorTextContains('#position-' . $article->getId()->toRfc4122(), 'reserviert');
    }

    public function testSoldArticleUnavailableAndNotInSum(): void
    {
        $client = static::createClient();
        $free = ArticleFactory::createOne(['price' => 10000]);
        $sold = ArticleFactory::new()->sold()->create(['price' => 50000]);
        $this->fillGuestCart($client, [$free, $sold]);

        $client->request('GET', '/warenkorb');

        $item = '#position-' . $sold->getId()->toRfc4122();
        self::assertSelectorTextContains($item, 'nicht mehr verfügbar');
        self::assertSelectorNotExists($item . ' turbo-frame');
        self::assertSelectorTextContains('#warenkorb-summe', '100,00');
        self::assertSelectorTextNotContains('#warenkorb-summe', '600,00');
    }

    public function testUnknownArticleWithoutError(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $unknown = Uuid::v7();
        $this->fillGuestCart($client, [$article]);
        $this->addUnknownArticleToGuestCart($client, $unknown);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#position-' . $unknown->toRfc4122(), 'Unbekannte Ware');
    }

    public function testButtonsHaveContextAndClearAsksForConfirmation(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $name = $article->getManufacturer()->getName() . ' ' . $article->getProductModel()->getName() . ' '
            . $article->getProductVersion()->getName() . ' ' . $article->getColor()->getName();

        $client->request('GET', '/warenkorb');

        $item = '#position-' . $article->getId()->toRfc4122();
        self::assertSelectorExists(sprintf('%s form.entfernen button[aria-label="Entfernen: %s"]', $item, $name));
        self::assertSelectorExists(sprintf('%s turbo-frame a[aria-label="Variante tauschen: %s"]', $item, $name));
        self::assertSelectorExists('form.leeren[data-turbo-confirm="Warenkorb wirklich leeren?"]');
    }

    public function testNoCheckout(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);

        $client->request('GET', '/warenkorb');

        self::assertStringNotContainsStringIgnoringCase('Zur Kasse', (string) $client->getResponse()->getContent());
    }

    public function testOrderOnlyWithItemsAndWithDemoNotice(): void
    {
        $client = static::createClient();

        $client->request('GET', '/warenkorb');
        self::assertSelectorNotExists('form.bestellen');

        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $client->request('GET', '/warenkorb');

        self::assertSelectorExists('form.bestellen[action="/bestellung/starten"] button');
        self::assertSelectorTextContains('#warenkorb-inhalt', 'Nur Demo');
        self::assertSelectorTextContains('#warenkorb-inhalt', '60 Minuten');
    }

    public function testOrderInProgressShowsLinkInsteadOfButton(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());

        $client->request('GET', '/warenkorb');

        self::assertSelectorNotExists('form.bestellen');
        self::assertSelectorExists('#warenkorb-inhalt a[href="/bestellung"]');
        self::assertSelectorTextContains('#warenkorb-inhalt', 'Zur laufenden Bestellung');
    }
}
