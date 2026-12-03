<?php

declare(strict_types=1);

namespace App\Order;

use Symfony\Component\Uid\Uuid;

/** An article including the price snapshot from the cart. */
final readonly class OrderItemInput
{
    public function __construct(
        public Uuid $articleId,
        public int $cartPrice,
    ) {
    }
}
