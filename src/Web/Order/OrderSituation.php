<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Entity\Order;
use App\Order\OrderStatus;

/** State of the order of the current buyer; the order is set except for `None`. */
final readonly class OrderSituation
{
    public function __construct(
        public OrderStage $stage,
        public ?Order $order = null,
    ) {
    }

    /** Single mapping of OrderStatus (and expiry) to the state of the web UI. */
    public static function fromOrder(Order $order, \DateTimeImmutable $now): self
    {
        // Compare to the second, as in the database.
        $now = $now->setTimestamp($now->getTimestamp());

        $stage = match ($order->getStatus()) {
            OrderStatus::Completed => OrderStage::Completed,
            OrderStatus::Canceled => OrderStage::Canceled,
            OrderStatus::InProgress => $order->isExpired($now)
                ? OrderStage::Expired
                : OrderStage::InProgress,
        };

        return new self($stage, $order);
    }
}
