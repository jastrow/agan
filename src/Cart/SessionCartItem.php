<?php

declare(strict_types=1);

namespace App\Cart;

use Symfony\Component\Uid\Uuid;

/** An item of the session cart that is to be taken over into the customer cart. */
final readonly class SessionCartItem
{
    public function __construct(
        public Uuid $articleId,
        public int $priceSnapshot,
        public \DateTimeImmutable $addedAt,
    ) {
    }
}
