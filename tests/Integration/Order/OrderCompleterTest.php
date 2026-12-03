<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Order\Buyer;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderCanceled;
use App\Order\Exception\OrderExpired;
use App\Order\Exception\OrderNotFound;
use App\Order\OrderStatus;
use App\Order\UnavailabilityReason;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class OrderCompleterTest extends KernelTestCase
{
    use OrderServicesTrait;
    use ClockSensitiveTrait;

    private const string NOW = '2026-06-15 10:00:00';

    protected function setUp(): void
    {
        self::mockTime(self::NOW);
    }

    public function testCompletionSellsArticlesAndRemovesReservations(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne(['price' => 1500]);
        $b = ArticleFactory::createOne(['price' => 2500]);
        $order = $this->startOrder(Buyer::customer($customer), $a, $b);
        self::mockTime('2026-06-15 10:20:00');

        $result = $this->completer()->complete(Buyer::customer($customer), $order->getId());

        self::assertSame($order, $result);
        self::assertSame(
            ['status' => 'bestellt', 'completed_at' => '2026-06-15 10:20:00', 'total' => 4000],
            $this->orderRow($order),
        );
        foreach ([$a, $b] as $article) {
            $row = $this->articleRow($article);
            self::assertTrue($row['sold']);
            self::assertSame('2026-06-15 10:20:00', $row['sold_at']);
            self::assertSame($order->getId()->toRfc4122(), $row['order_id']);
            self::assertNull($row['reserved_by_id']);
            self::assertNull($row['reserved_until']);
        }
    }

    public function testGuestCanCompleteWithSessionId(): void
    {
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::guest(null), $article);

        $this->completer()->complete(Buyer::guest($order->getId()), $order->getId());

        self::assertSame(OrderStatus::Completed, $order->getStatus());
        self::assertTrue($this->articleRow($article)['sold']);
    }

    public function testRemovesOnlyOrderedArticlesFromDbCart(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $remaining = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($a, $b, $remaining)->create();
        $order = $this->startOrder(Buyer::customer($customer), $a, $b);

        $this->completer()->complete(Buyer::customer($customer), $order->getId());

        $ids = $this->connection()->fetchFirstColumn(
            'SELECT p.article_id FROM cart_item p JOIN cart k ON k.id = p.cart_id '
            . 'WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
        self::assertSame([$remaining->getId()->toRfc4122()], $ids);
    }

    public function testRejectedAfterSixtyMinutesAndNothingSold(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), $article);
        // Boundary: `expiresAt` itself already counts as expired.
        self::mockTime('2026-06-15 11:00:00');

        try {
            $this->completer()->complete(Buyer::customer($customer), $order->getId());
            self::fail('BestellungAbgelaufen erwartet.');
        } catch (OrderExpired) {
            self::assertSame('in_bestellung', $this->orderRow($order)['status']);
            self::assertFalse($this->articleRow($article)['sold']);
            self::assertTrue($this->em()->isOpen());
        }
    }

    public function testCompletionPossibleOneSecondBeforeExpiry(): void
    {
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::guest(null), $article);
        self::mockTime('2026-06-15 10:59:59');

        $this->completer()->complete(Buyer::guest($order->getId()), $order->getId());

        self::assertTrue($this->articleRow($article)['sold']);
    }

    public function testAfterExpiryAnotherBuyerCanReserveTheArticle(): void
    {
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::guest(null), $article);
        self::mockTime('2026-06-15 11:00:00');
        try {
            $this->completer()->complete(Buyer::guest($order->getId()), $order->getId());
        } catch (OrderExpired) {
        }

        $newOrder = $this->startOrder(Buyer::guest(null), $article);

        self::assertSame($newOrder->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
    }

    public function testCanceledOrderIsRejected(): void
    {
        $customer = CustomerFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), ArticleFactory::createOne());
        $this->canceler()->cancel(Buyer::customer($customer), $order->getId());

        $this->expectException(OrderCanceled::class);
        $this->completer()->complete(Buyer::customer($customer), $order->getId());
    }

    public function testAlreadyCompletedOrderIsRejected(): void
    {
        $customer = CustomerFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), ArticleFactory::createOne());
        $this->completer()->complete(Buyer::customer($customer), $order->getId());

        $this->expectException(OrderAlreadyCompleted::class);
        $this->completer()->complete(Buyer::customer($customer), $order->getId());
    }

    public function testForeignCustomerGetsNotFound(): void
    {
        $customer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), $article);

        try {
            $this->completer()->complete(Buyer::customer($otherCustomer), $order->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (OrderNotFound) {
            self::assertSame('in_bestellung', $this->orderRow($order)['status']);
            self::assertFalse($this->articleRow($article)['sold']);
        }
    }

    public function testCustomerCannotCompleteGuestOrder(): void
    {
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::guest(null), $article);

        try {
            $this->completer()->complete(Buyer::customer(CustomerFactory::createOne()), $order->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (OrderNotFound) {
            self::assertSame('in_bestellung', $this->orderRow($order)['status']);
            self::assertFalse($this->articleRow($article)['sold']);
            self::assertSame($order->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
        }
    }

    public function testUnknownOrderGetsNotFound(): void
    {
        $this->expectException(OrderNotFound::class);
        $this->completer()->complete(Buyer::customer(CustomerFactory::createOne()), Uuid::v7());
    }

    public function testDeletedArticlePreventsCompletionWithoutChange(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), $a, $b);
        $b->markDeleted(new \DateTimeImmutable(self::NOW));
        $this->em()->flush();

        try {
            $this->completer()->complete(Buyer::customer($customer), $order->getId());
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (ArticlesNotOrderable $e) {
            self::assertCount(1, $e->getArticles());
            self::assertTrue($e->getArticles()[0]['articleId']->equals($b->getId()));
            self::assertSame(UnavailabilityReason::Deleted, $e->getArticles()[0]['reason']);
            self::assertSame('in_bestellung', $this->orderRow($order)['status']);
            self::assertFalse($this->articleRow($a)['sold']);
            self::assertSame($order->getId()->toRfc4122(), $this->articleRow($a)['reserved_by_id']);
            self::assertTrue($this->em()->isOpen());
        }
    }

    public function testArticleNoLongerReservedByThisOrderPreventsCompletion(): void
    {
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::guest(null), $article);
        $other = $this->startOrder(Buyer::guest(null), ArticleFactory::createOne());
        $article->reserve($other, $other->getExpiresAt());
        $this->em()->flush();

        try {
            $this->completer()->complete(Buyer::guest($order->getId()), $order->getId());
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (ArticlesNotOrderable $e) {
            self::assertSame(UnavailabilityReason::Reserved, $e->getArticles()[0]['reason']);
            self::assertFalse($this->articleRow($article)['sold']);
        }
    }
}
