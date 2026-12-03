<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Order;
use App\Order\OrderStatus;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\GuestCartTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CompleteOrderTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GuestCartTrait;

    private ?string $token = null;

    protected function setUp(): void
    {
        $this->token = null;
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCompletionSellsArticlesClearsItemsAndForgetsOrder(): void
    {
        $client = static::createClient();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $c = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$a, $b, $c]);
        $this->startOrder($client);

        $this->complete($client);

        self::assertResponseRedirects('http://localhost/bestellung/bestaetigung', 303);
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Completed, $this->orders()[0]->getStatus());
        foreach ([$a, $b, $c] as $article) {
            $row = $this->articleRow($article->getId()->toRfc4122());
            self::assertTrue((bool) $row['sold']);
            self::assertNotNull($row['sold_at']);
            self::assertNull($row['reserved_by_id']);
            self::assertNotNull($row['order_id']);
        }
        self::assertSame([], $this->guestCartArticleIds($client));

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);
    }

    public function testConfirmationShowsSumAndItemsOnce(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $this->startOrder($client);
        $this->complete($client);

        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bestellung abgeschlossen');
        self::assertSelectorTextContains('main', 'keine Zahlung');
        self::assertSelectorTextContains('main', $article->getProductModel()->getName());
        self::assertSelectorExists('#bestellung-summe');
        self::assertSelectorNotExists('#flash-meldungen .alert');

        $client->request('GET', '/bestellung/bestaetigung');
        self::assertResponseRedirects('http://localhost/', 303);
    }

    public function testConfirmationWithoutCompletionRedirectsToShop(): void
    {
        $client = static::createClient();

        $client->request('GET', '/bestellung/bestaetigung');

        self::assertResponseRedirects('http://localhost/', 303);
    }

    public function testExpiredOrderIsNotSold(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $this->startOrder($client);
        $this->token = $this->csrfToken($client);

        self::mockTime('2026-06-15 11:01:00');
        $this->complete($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Bestellung ist abgelaufen.');
        self::assertFalse((bool) $this->articleRow($article->getId()->toRfc4122())['sold']);
        self::assertSame(OrderStatus::InProgress, $this->orders()[0]->getStatus());
    }

    public function testCanceledOrderReportsWithoutError(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $this->startOrder($client);
        $crawler = $client->request('GET', '/bestellung');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $order = $em->getRepository(Order::class)->findAll()[0];
        $now = self::getContainer()->get(ClockInterface::class)->now();
        $order->cancel(\DateTimeImmutable::createFromInterface($now));
        $em->flush();

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert', 'Die Bestellung wurde abgebrochen.');
        self::assertFalse((bool) $this->articleRow($article->getId()->toRfc4122())['sold']);
    }

    public function testCompletingTwiceReportsNoOrder(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);
        $this->complete($client);

        $this->complete($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testOverviewContainsCompletionForm(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);

        $client->request('GET', '/bestellung');

        self::assertSelectorExists('form[action="/bestellung/abschliessen"] button[type="submit"]');
        self::assertSelectorTextContains('form[action="/bestellung/abschliessen"]', 'Verbindlich bestellen');
    }

    public function testWithoutCsrfTokenIs403(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $this->startOrder($client);

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => 'falsch'], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse((bool) $this->articleRow($article->getId()->toRfc4122())['sold']);
    }

    public function testSixthCompletionIs429AndStartLimitRemainsSeparate(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);
        for ($i = 0; $i < 5; ++$i) {
            $this->complete($client);
            self::assertNotSame(429, $client->getResponse()->getStatusCode());
        }

        $this->complete($client);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertSelectorTextContains('main', 'Zu viele Versuche');

        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);
        self::assertResponseRedirects('http://localhost/bestellung', 303);
    }

    private function csrfToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/bestellung');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    private function startOrder(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
    }

    private function complete(KernelBrowser $client): void
    {
        // The overview exists only with a running order; the token is stable per session.
        $this->token ??= $this->csrfToken($client);
        $token = $this->token;
        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);
    }

    /** @return list<Order> */
    private function orders(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Order::class)->findAll();
    }

    /** @return array<string, mixed> */
    private function articleRow(string $id): array
    {
        $row = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
            'SELECT * FROM article WHERE id = ?',
            [$id],
        );
        self::assertIsArray($row);

        return $row;
    }
}
