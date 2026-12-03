<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Order;

use App\Entity\Order;
use App\Web\Order\OrderSituation;
use App\Web\Order\OrderStage;
use PHPUnit\Framework\TestCase;

final class OrderSituationTest extends TestCase
{
    public function testInProgressBeforeExpiryIsRunning(): void
    {
        $order = new Order(null, new \DateTimeImmutable('2026-06-15 10:00:00'));

        $situation = OrderSituation::fromOrder($order, new \DateTimeImmutable('2026-06-15 10:59:59'));

        self::assertSame(OrderStage::InProgress, $situation->stage);
        self::assertSame($order, $situation->order);
    }

    public function testInProgressAfterExpiryIsExpired(): void
    {
        $order = new Order(null, new \DateTimeImmutable('2026-06-15 10:00:00'));

        $situation = OrderSituation::fromOrder($order, new \DateTimeImmutable('2026-06-15 11:00:00'));

        self::assertSame(OrderStage::Expired, $situation->stage);
    }

    public function testCompletedIsCompleted(): void
    {
        $order = new Order(null, new \DateTimeImmutable('2026-06-15 10:00:00'));
        $order->complete(new \DateTimeImmutable('2026-06-15 10:05:00'));

        $situation = OrderSituation::fromOrder($order, new \DateTimeImmutable('2026-06-15 12:00:00'));

        self::assertSame(OrderStage::Completed, $situation->stage);
    }

    public function testCanceledIsCanceled(): void
    {
        $order = new Order(null, new \DateTimeImmutable('2026-06-15 10:00:00'));
        $order->cancel(new \DateTimeImmutable('2026-06-15 10:05:00'));

        $situation = OrderSituation::fromOrder($order, new \DateTimeImmutable('2026-06-15 10:06:00'));

        self::assertSame(OrderStage::Canceled, $situation->stage);
    }
}
