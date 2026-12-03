<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Order;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\GuestCartTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class StartOrderTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GuestCartTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testStartReservesAllArticlesForSixtyMinutesAndRedirectsToOverview(): void
    {
        $client = static::createClient();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$a, $b]);

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $order = $this->orders()[0];
        foreach ([$a, $b] as $article) {
            $row = $this->articleRow($article->getId()->toRfc4122());
            self::assertSame($order->getId()->toRfc4122(), $row['reserved_by_id']);
            self::assertSame('2026-06-15 11:00:00', substr((string) $row['reserved_until'], 0, 19));
        }
    }

    public function testEmptyCartShowsMessage(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, []);

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Der Warenkorb ist leer.');
        self::assertCount(0, $this->orders());
    }

    public function testSoldArticleNamesReasonAndReservesNothing(): void
    {
        $client = static::createClient();
        $free = ArticleFactory::createOne();
        $sold = ArticleFactory::new()->sold()->create();
        $this->fillGuestCart($client, [$free, $sold]);
        $name = $sold->getManufacturer()->getName() . ' ' . $sold->getProductModel()->getName() . ' '
            . $sold->getProductVersion()->getName();

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-danger',
            'Nicht bestellbar: ' . $name . ' (verkauft)',
        );
        self::assertNull($this->articleRow($free->getId()->toRfc4122())['reserved_by_id']);
        self::assertCount(2, $this->guestCartArticleIds($client));
    }

    public function testArticleReservedByOtherIsReserved(): void
    {
        $client = static::createClient();
        $reserved = ArticleFactory::new()->reserved()->create();
        $this->fillGuestCart($client, [$reserved]);

        $this->startOrder($client);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-danger', '(reserviert)');
    }

    public function testStartWithOrderInProgressCreatesNoNewOne(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);
        $first = $this->orders()[0]->getId()->toRfc4122();

        $this->startOrder($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $all = $this->orders();
        self::assertCount(1, $all);
        self::assertSame($first, $all[0]->getId()->toRfc4122());
    }

    public function testWithoutCsrfTokenIs403(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);

        $client->request('POST', '/bestellung/starten', ['_csrf_token' => 'falsch'], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->orders());
    }

    public function testSixthStartWithinOneHourIs429(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->fillGuestCart($client, []);
        for ($i = 0; $i < 5; ++$i) {
            $this->startOrder($client);
            self::assertResponseRedirects('http://localhost/warenkorb', 303);
        }

        $this->startOrder($client);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertSelectorTextContains('main', 'Zu viele Versuche');
        self::assertSelectorTextContains('main', 'Minuten');
    }

    private function startOrder(KernelBrowser $client): void
    {
        ArticleFactory::createOne();
        $crawler = $client->request('GET', '/');
        if ($crawler->filter('input[name="_csrf_token"]')->count() === 0) {
            // With a running order the shop forms are disabled; the overview provides a token.
            $crawler = $client->request('GET', '/bestellung');
        }
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $token], server: [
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

    /** @return array{reserved_by_id: ?string, reserved_until: ?string} */
    private function articleRow(string $id): array
    {
        $row = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
            'SELECT reserved_by_id, reserved_until FROM article WHERE id = ?',
            [$id],
        );
        self::assertIsArray($row);

        return ['reserved_by_id' => $row['reserved_by_id'], 'reserved_until' => $row['reserved_until']];
    }
}
