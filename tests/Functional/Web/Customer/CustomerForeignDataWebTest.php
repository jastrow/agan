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
use App\Tests\Support\CustomerWebLoginTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Actions on foreign data stay ineffective (no voter: data is loaded only via the buyer of the session). */
final class CustomerForeignDataWebTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;

    private const array ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCustomerDoesNotSeeForeignCart(): void
    {
        [$client] = $this->loggedIn();
        $otherCustomer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($otherCustomer, [$article]);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#position-' . $article->getId()->toRfc4122());
        self::assertSelectorTextSame('#warenkorb-badge .badge', '0');
    }

    public function testCustomerRemoveDoesNotAffectForeignCart(): void
    {
        [$client] = $this->loggedIn();
        $otherCustomer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($otherCustomer, [$article]);
        $token = $this->token($client);

        $client->request(
            'POST',
            '/warenkorb/entfernen/' . $article->getId()->toRfc4122(),
            ['_csrf_token' => $token],
            server: self::ORIGIN,
        );

        self::assertResponseRedirects('http://localhost/', 303); // back to the page of the token (referer)
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
        self::assertSame([$article->getId()->toRfc4122()], $this->dbIds($otherCustomer));
    }

    public function testCustomerCancelDoesNotAffectForeignOrderInProgress(): void
    {
        [$client] = $this->loggedIn();
        [$otherCustomer, $article] = $this->foreignOrderInProgress();
        $token = $this->token($client);

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
        self::assertSame(OrderStatus::InProgress, $this->orders()[0]->getStatus());
        self::assertNotNull($this->lockedBy($article));
        self::assertSame([$article->getId()->toRfc4122()], $this->dbIds($otherCustomer));
    }

    public function testCustomerCompleteDoesNotAffectForeignOrder(): void
    {
        [$client] = $this->loggedIn();
        [, $article] = $this->foreignOrderInProgress();
        $token = $this->token($client);

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
        self::assertSame(OrderStatus::InProgress, $this->orders()[0]->getStatus());
        self::assertFalse((bool) $this->articleRow($article)['sold']);
    }

    public function testGuestDoesNotSeeCustomerOrderInProgress(): void
    {
        $client = self::createClient();
        [, $article] = $this->foreignOrderInProgress();

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);

        $crawler = $client->request('GET', '/');
        self::assertSelectorTextNotContains('main', 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        self::assertSame(OrderStatus::InProgress, $this->orders()[0]->getStatus());
        self::assertNotNull($this->lockedBy($article));
    }

    public function testCustomerOverviewShowsNoGuestOrderOfSession(): void
    {
        [$client] = $this->loggedIn();
        OrderFactory::new()->create();

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    /** @return array{0: KernelBrowser, 1: Customer} */
    private function loggedIn(): array
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');

        return [$client, $customer];
    }

    /** @return array{0: Customer, 1: Article} foreign customer with a running order and a reserved article */
    private function foreignOrderInProgress(): array
    {
        $otherCustomer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($otherCustomer, [$article]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $current = $em->find(Customer::class, $otherCustomer->getId());
        self::assertNotNull($current);
        self::getContainer()->get(CustomerOrderFlow::class)->start($current);

        return [$otherCustomer, $article];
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

    private function token(KernelBrowser $client): string
    {
        ArticleFactory::createOne();
        $crawler = $client->request('GET', '/');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    /** @return list<Order> */
    private function orders(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Order::class)->findAll();
    }

    private function lockedBy(Article $article): mixed
    {
        return $this->articleRow($article)['reserved_by_id'];
    }

    /** @return array<string, mixed> */
    private function articleRow(Article $article): array
    {
        $row = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
            'SELECT * FROM article WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
        self::assertIsArray($row);

        return $row;
    }
}
