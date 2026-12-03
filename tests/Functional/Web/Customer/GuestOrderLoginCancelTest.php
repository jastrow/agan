<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Order;
use App\Order\OrderStatus;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\GuestCartTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class GuestOrderLoginCancelTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;
    use GuestCartTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testLoginCancelsGuestOrderReleasesArticlesAndCustomerCanOrder(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        self::assertResponseRedirects('http://localhost/bestellung', 303);
        self::assertNotNull($this->lockedBy($article->getId()->toRfc4122()));

        $this->customerLogin($client, 'max@example.com');

        $orders = $this->orders();
        self::assertCount(1, $orders);
        self::assertSame(OrderStatus::Canceled, $orders[0]->getStatus());
        self::assertNull($this->lockedBy($article->getId()->toRfc4122()));

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $crawler = $client->followRedirect();
        self::assertSelectorExists('#position-' . $article->getId()->toRfc4122());
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
        self::assertSelectorNotExists('.alert-warning');

        $client->submit($crawler->filter('form.bestellen')->form());

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $orders = $this->orders();
        self::assertCount(2, $orders);
        $newOrders = array_values(array_filter(
            $orders,
            static fn (Order $b): bool => $b->getStatus() === OrderStatus::InProgress,
        ));
        self::assertCount(1, $newOrders);
        self::assertSame($customer->getId()->toRfc4122(), $newOrders[0]->getCustomer()?->getId()->toRfc4122());
        self::assertSame($newOrders[0]->getId()->toRfc4122(), $this->lockedBy($article->getId()->toRfc4122()));
    }

    /** @return list<Order> */
    private function orders(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Order::class)->findAll();
    }

    private function lockedBy(string $articleId): ?string
    {
        $value = self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT reserved_by_id FROM article WHERE id = ?', [$articleId]);

        return \is_string($value) ? $value : null;
    }
}
