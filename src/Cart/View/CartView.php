<?php

declare(strict_types=1);

namespace App\Cart\View;

final readonly class CartView
{
    /**
     * @param list<CartItemView> $items
     * @param int $total cents, snapshots of available items only
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $count,
    ) {
    }
}
