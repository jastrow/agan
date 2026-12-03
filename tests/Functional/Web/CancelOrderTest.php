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
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CancelOrderTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GuestCartTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCancelReleasesReservationsLeavesCartUnchangedAndEndsOrder(): void
    {
        $client = static::createClient();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$a, $b]);
        $this->startOrder($client);

        $this->cancel($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Bestellung wurde abgebrochen.');
        foreach ([$a, $b] as $article) {
            self::assertNull($this->lockedBy($article->getId()->toRfc4122()));
        }
        self::assertSame(OrderStatus::Canceled, $this->orders()[0]->getStatus());
        self::assertCount(2, $this->guestCartArticleIds($client));

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);
    }

    public function testCancelingTwiceIsIdempotentWithMessage(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);
        $this->cancel($client);

        $this->cancel($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
        self::assertSame(OrderStatus::Canceled, $this->orders()[0]->getStatus());
    }

    public function testExpiredOrderCanBeCanceledWithoutError(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $this->startOrder($client);

        self::mockTime('2026-06-15 11:01:00');
        $this->cancel($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Bestellung wurde abgebrochen.');
        self::assertSame(OrderStatus::Canceled, $this->orders()[0]->getStatus());
        self::assertNull($this->lockedBy($article->getId()->toRfc4122()));
    }

    public function testWithoutOrderInProgressReportsNoOrder(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);

        $this->cancel($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testOverviewContainsCancelFormWithConfirmation(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);

        $client->request('GET', '/bestellung');

        self::assertSelectorExists('form[action="/bestellung/abbrechen"][data-turbo-confirm]');
    }

    public function testWithoutCsrfTokenIs403(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $this->startOrder($client);

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => 'falsch'], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::InProgress, $this->orders()[0]->getStatus());
    }

    private function startOrder(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        self::assertResponseRedirects('http://localhost/bestellung', 303);
    }

    private function cancel(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        if ($crawler->filter('input[name="_csrf_token"]')->count() === 0) {
            // With a running order the cart has no forms anymore; the overview provides the token.
            $crawler = $client->request('GET', '/bestellung');
        }
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: [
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

    private function lockedBy(string $id): ?string
    {
        $value = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne(
            'SELECT reserved_by_id FROM article WHERE id = ?',
            [$id],
        );

        return $value === false ? null : $value;
    }
}
