<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Cart\CustomerCart;
use App\Entity\Article;
use App\Entity\Customer;
use App\Entity\Order;
use App\Order\CustomerOrderFlow;
use App\Order\OrderStatus;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CustomerOrderWebTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCustomerStartsOrderArticlesReservedLockedUntilInSixtyMinutes(): void
    {
        [$client, $customer] = $this->loggedIn();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$a, $b]);

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $orders = $this->orders();
        self::assertCount(1, $orders);
        self::assertSame($customer->getId()->toRfc4122(), $orders[0]->getCustomer()?->getId()->toRfc4122());
        foreach ([$a, $b] as $article) {
            $row = $this->articleRow($article->getId()->toRfc4122());
            self::assertSame($orders[0]->getId()->toRfc4122(), $row['reserved_by_id']);
            self::assertSame('2026-06-15 11:00:00', substr((string) $row['reserved_until'], 0, 19));
        }
    }

    public function testCustomerStartWithEmptyCartShowsMessageNothingReserved(): void
    {
        [$client] = $this->loggedIn();

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Der Warenkorb ist leer.');
        self::assertCount(0, $this->orders());
    }

    public function testCustomerStartWithSoldArticleNamesArticleAndReason(): void
    {
        [$client, $customer] = $this->loggedIn();
        $free = ArticleFactory::createOne();
        $sold = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$free, $sold]);
        $name = $sold->getManufacturer()->getName() . ' ' . $sold->getProductModel()->getName() . ' '
            . $sold->getProductVersion()->getName();
        $this->markSold($sold);

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-danger',
            'Nicht bestellbar: ' . $name . ' (verkauft)',
        );
        self::assertNull($this->articleRow($free->getId()->toRfc4122())['reserved_by_id']);
        self::assertCount(0, $this->orders());
    }

    public function testCustomerStartWithOrderInProgressRedirectsToOverviewWithoutNewOrder(): void
    {
        [$client, $customer] = $this->loggedIn();
        $this->fillDbCart($customer, [ArticleFactory::createOne()]);
        $this->startOrder($client);
        $first = $this->orders()[0]->getId()->toRfc4122();

        $this->fetchToken($client);
        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $orders = $this->orders();
        self::assertCount(1, $orders);
        self::assertSame($first, $orders[0]->getId()->toRfc4122());
    }

    public function testCustomerOverviewShowsItemsSumAndReservedUntil(): void
    {
        [$client, $customer] = $this->loggedIn();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$article]);
        $this->startOrder($client);

        $client->request('GET', '/bestellung');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#bestellung-gesperrt-bis', '15.06.2026 13:00');
        self::assertSelectorCount(1, '#position-' . $article->getId()->toRfc4122());
        self::assertSelectorExists('#bestellung-summe');
    }

    public function testCustomerCompletesConfirmationAndItemsRemovedFromCart(): void
    {
        [$client, $customer] = $this->loggedIn();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$article]);
        $this->startOrder($client);
        $this->fetchToken($client);

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/bestellung/bestaetigung', 303);
        self::assertSame(OrderStatus::Completed, $this->orders()[0]->getStatus());
        self::assertTrue((bool) $this->articleRow($article->getId()->toRfc4122())['sold']);
        self::assertSame([], $this->dbIds($customer));
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Bestellung abgeschlossen');
        self::assertSelectorTextContains('main', $article->getProductModel()->getName());
        self::assertSelectorTextSame('#warenkorb-badge .badge', '0');
    }

    public function testCustomerCancelsReleasesReservationsAndCartIsEditableAgain(): void
    {
        [$client, $customer] = $this->loggedIn();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$article]);
        $this->startOrder($client);
        $this->fetchToken($client);

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Bestellung wurde abgebrochen.');
        self::assertSame(OrderStatus::Canceled, $this->orders()[0]->getStatus());
        self::assertNull($this->articleRow($article->getId()->toRfc4122())['reserved_by_id']);
        self::assertSelectorExists('form.entfernen');
        self::assertSame([$article->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerCompleteAfterExpiryReportsExpired(): void
    {
        [$client, $customer] = $this->loggedIn();
        $this->fillDbCart($customer, [ArticleFactory::createOne()]);
        $this->startOrder($client);
        $this->fetchToken($client);

        self::mockTime('2026-06-15 11:00:00');
        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Die Bestellung ist abgelaufen. Bitte neu bestellen.',
        );
        self::assertNotSame(OrderStatus::Completed, $this->orders()[0]->getStatus());
    }

    public function testCustomerCartIsLockedDuringOrderInProgressForAddRemoveClearSwap(): void
    {
        [$client, $customer] = $this->loggedIn();
        $productVersion = ProductVersionFactory::createOne();
        $inCart = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $newArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillDbCart($customer, [$inCart]);
        $this->startOrder($client);
        $this->fetchToken($client);
        $a = $inCart->getId()->toRfc4122();
        $n = $newArticle->getId()->toRfc4122();

        foreach (
            [
            '/warenkorb/hinzufuegen/' . $n,
            '/warenkorb/entfernen/' . $a,
            '/warenkorb/leeren',
            '/warenkorb/tauschen/' . $a . '/' . $n,
            ] as $path
        ) {
            $client->request('POST', $path, ['_csrf_token' => $this->token], server: self::ORIGIN);

            self::assertResponseRedirects('http://localhost/bestellung', 303, $path);
            $client->followRedirect();
            self::assertSelectorTextContains(
                '#flash-meldungen .alert-warning',
                'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.',
            );
            self::assertSame([$a], $this->dbIds($customer), $path);
        }
    }

    public function testShopShowsLockedButtonDuringCustomerOrderInProgress(): void
    {
        [$client, $customer] = $this->loggedIn();
        $this->fillDbCart($customer, [ArticleFactory::createOne()]);
        $otherArticle = ArticleFactory::createOne();
        $this->startOrder($client);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.');
        self::assertSelectorNotExists(
            'form[action$="/warenkorb/hinzufuegen/' . $otherArticle->getId()->toRfc4122() . '"]',
        );
    }

    public function testOrderStartedInApiIsShownInWeb(): void
    {
        [$client, $customer] = $this->loggedIn();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$article]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $current = $em->find(Customer::class, $customer->getId());
        self::assertNotNull($current);
        self::getContainer()->get(CustomerOrderFlow::class)->start($current);

        $client->request('GET', '/bestellung');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#position-' . $article->getId()->toRfc4122());
    }

    public function testCustomerOverviewWithoutOrderRedirectsToCart(): void
    {
        [$client] = $this->loggedIn();

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testCustomerSixthStartReturns429WithRetryAfter(): void
    {
        [$client] = $this->loggedIn();
        $client->disableReboot();
        for ($i = 0; $i < 5; ++$i) {
            $this->startOrder($client);
            self::assertResponseRedirects('http://localhost/warenkorb', 303);
        }

        $this->startOrder($client);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
    }

    public function testCustomerThrottlingIsIndependentOfGuestIpLimit(): void
    {
        [$client, $customer] = $this->loggedIn();
        $client->disableReboot();
        $limiter = self::getContainer()->get('limiter.order_start');
        $limiter->create('ip:127.0.0.1')->consume(5);
        $this->fillDbCart($customer, [ArticleFactory::createOne()]);

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
    }

    public function testCustomerAndApiShareStartLimit(): void
    {
        [$client, $customer] = $this->loggedIn();
        $client->disableReboot();
        $limiter = self::getContainer()->get('limiter.order_start');
        $limiter->create('customer:' . $customer->getId()->toRfc4122())->consume(5);

        $this->startOrder($client);

        self::assertResponseStatusCodeSame(429);
    }

    public function testForeignOrderInProgressIsNotShownInWeb(): void
    {
        [$client] = $this->loggedIn();
        OrderFactory::new()->forCustomer(CustomerFactory::createOne())->create();

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
    }

    private const array ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];

    private string $token = '';

    /** @return array{0: KernelBrowser, 1: Customer} */
    private function loggedIn(): array
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');

        return [$client, $customer];
    }

    /** @param list<Article> $articles */
    private function fillDbCart(Customer $customer, array $articles): void
    {
        $service = self::getContainer()->get(CustomerCart::class);
        foreach ($articles as $article) {
            $service->add($customer, $article->getId());
        }
    }

    /** @return list<string> */
    private function dbIds(Customer $customer): array
    {
        $service = self::getContainer()->get(CustomerCart::class);

        return array_map(static fn ($id): string => $id->toRfc4122(), $service->articleIds($customer));
    }

    private function fetchToken(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/bestellung');
        $this->token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    /** Starts via the form in the cart. */
    private function startOrder(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $form = $crawler->filter('form.bestellen');
        if ($form->count() > 0) {
            $client->submit($form->form());

            return;
        }

        // Empty cart: the form is missing, the token comes from the shop (CSRF token is stable per session).
        ArticleFactory::createOne();
        $crawler = $client->request('GET', '/');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $token], server: self::ORIGIN);
    }

    private function markSold(Article $article): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement(
            'UPDATE article SET sold = true WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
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
