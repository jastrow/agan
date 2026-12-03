<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class OrderOverviewTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GuestCartTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testOverviewShowsItemsPricesDeviationSumAndReservationTime(): void
    {
        $client = static::createClient();
        $a = ArticleFactory::createOne(['price' => 20000]);
        $b = ArticleFactory::createOne(['price' => 10050]);
        $this->fillGuestCart($client, [$a, $b], [$a->getId()->toRfc4122() => 15000]);
        $this->startOrder($client);

        $client->request('GET', '/order');

        self::assertResponseIsSuccessful();
        $itemA = '#item-' . $a->getId()->toRfc4122();
        self::assertSelectorTextContains($itemA, $a->getProductModel()->getName());
        self::assertSelectorTextContains($itemA, 'Warenkorb-Preis: 150,00');
        self::assertSelectorTextContains($itemA, 'Bestellpreis: 200,00');
        self::assertSelectorTextContains($itemA, 'Preis geändert');
        $itemB = '#item-' . $b->getId()->toRfc4122();
        self::assertSelectorTextContains($itemB, 'Bestellpreis: 100,50');
        self::assertSelectorTextNotContains($itemB, 'Preis geändert');
        self::assertSelectorTextContains('#order-total', '300,50');
        self::assertSelectorTextContains('#order-reserved-until', '15.06.2026 13:00');
    }

    public function testWithoutSessionRedirectWithoutCookie(): void
    {
        $client = static::createClient();

        $client->request('GET', '/order');

        self::assertResponseRedirects('http://localhost/cart', 303);
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    public function testWithSessionWithoutOrderReportsNoOrder(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);

        $client->request('GET', '/order');

        self::assertResponseRedirects('http://localhost/cart', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testExpiredOrderRedirectsWithMessage(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);

        self::mockTime('2026-06-15 11:00:00');
        $client->request('GET', '/order');

        self::assertResponseRedirects('http://localhost/cart', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-messages .alert-info',
            'Die Bestellung ist abgelaufen. Bitte neu bestellen.',
        );
    }

    public function testForeignSessionDoesNotReachOrder(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);

        $client->restart();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $client->request('GET', '/order');

        self::assertResponseRedirects('http://localhost/cart', 303);
    }

    private function startOrder(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/cart');
        $client->submit($crawler->filter('form.order')->form());
        self::assertResponseRedirects('http://localhost/order', 303);
    }
}
