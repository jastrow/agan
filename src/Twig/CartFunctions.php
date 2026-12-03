<?php

declare(strict_types=1);

namespace App\Twig;

use App\Web\Cart\CartActions;
use App\Web\Order\OrderSourceSelector;
use Twig\Attribute\AsTwigFunction;

final readonly class CartFunctions
{
    public function __construct(
        private CartActions $actions,
        private OrderSourceSelector $orderSourceSelector,
    ) {
    }

    /** Number of items in the guest cart; 0 without a session, without starting one. */
    #[AsTwigFunction('cart_count')]
    public function cartCount(): int
    {
        return $this->actions->count();
    }

    /** Is an order of the current buyer running? Guest without a session: false, without starting one. */
    #[AsTwigFunction('order_in_progress')]
    public function orderInProgress(): bool
    {
        return $this->orderSourceSelector->getCurrent()->isInProgress();
    }
}
