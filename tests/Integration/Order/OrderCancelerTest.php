<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Order\Buyer;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderNotFound;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class OrderCancelerTest extends KernelTestCase
{
    use OrderServicesTrait;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCancelSetsStatusAndReleasesReservations(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), $a, $b);
        self::mockTime('2026-06-15 10:10:00');

        $this->canceler()->cancel(Buyer::customer($customer), $order->getId());

        self::assertSame('abgebrochen', $this->orderRow($order)['status']);
        foreach ([$a, $b] as $article) {
            self::assertNull($this->articleRow($article)['reserved_by_id']);
            self::assertNull($this->articleRow($article)['reserved_until']);
            self::assertFalse($this->articleRow($article)['sold']);
        }
    }

    public function testCompletedOrderCannotBeCanceled(): void
    {
        $customer = CustomerFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), ArticleFactory::createOne());
        $this->completer()->complete(Buyer::customer($customer), $order->getId());

        $this->expectException(OrderAlreadyCompleted::class);
        $this->canceler()->cancel(Buyer::customer($customer), $order->getId());
    }

    public function testAlreadyCanceledOrderIsIdempotent(): void
    {
        $customer = CustomerFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), ArticleFactory::createOne());
        $this->canceler()->cancel(Buyer::customer($customer), $order->getId());

        $this->canceler()->cancel(Buyer::customer($customer), $order->getId());

        self::assertSame('abgebrochen', $this->orderRow($order)['status']);
    }

    public function testExpiredInProgressOrderCanBeCanceled(): void
    {
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::guest(null), $article);
        self::mockTime('2026-06-15 12:00:00');

        $this->canceler()->cancel(Buyer::guest($order->getId()), $order->getId());

        self::assertSame('abgebrochen', $this->orderRow($order)['status']);
        self::assertNull($this->articleRow($article)['reserved_by_id']);
    }

    public function testArticleNewlyReservedByOtherAfterExpiryStaysUntouched(): void
    {
        $article = ArticleFactory::createOne();
        $oldOrder = $this->startOrder(Buyer::guest(null), $article);
        self::mockTime('2026-06-15 11:30:00');
        $newOrder = $this->startOrder(Buyer::guest(null), $article);

        $this->canceler()->cancel(Buyer::guest($oldOrder->getId()), $oldOrder->getId());

        self::assertSame('abgebrochen', $this->orderRow($oldOrder)['status']);
        self::assertSame($newOrder->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
        self::assertSame('2026-06-15 12:30:00', $this->articleRow($article)['reserved_until']);
    }

    public function testForeignOrderGetsNotFound(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), $article);

        try {
            $this->canceler()->cancel(Buyer::customer(CustomerFactory::createOne()), $order->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (OrderNotFound) {
            self::assertSame('in_bestellung', $this->orderRow($order)['status']);
            self::assertSame($order->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
        }
    }

    public function testCustomerCannotCancelGuestOrder(): void
    {
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::guest(null), $article);

        try {
            $this->canceler()->cancel(Buyer::customer(CustomerFactory::createOne()), $order->getId());
            self::fail('BestellungNichtGefunden erwartet.');
        } catch (OrderNotFound) {
            self::assertSame('in_bestellung', $this->orderRow($order)['status']);
            self::assertSame($order->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
        }
    }

    public function testUnknownOrderGetsNotFound(): void
    {
        $this->expectException(OrderNotFound::class);
        $this->canceler()->cancel(Buyer::guest(null), Uuid::v7());
    }
}
