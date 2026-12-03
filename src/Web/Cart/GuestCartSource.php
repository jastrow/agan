<?php

declare(strict_types=1);

namespace App\Web\Cart;

use App\Cart\AddToCartResult;
use App\Cart\SessionCart;
use App\Cart\SessionCartItem;
use App\Cart\View\CartView;
use App\Web\ExistingSession;
use Symfony\Component\Uid\Uuid;

/** Guest cart in the session. Read access does not start a new session if none exists. */
final readonly class GuestCartSource implements CartSource
{
    public function __construct(
        private SessionCart $cart,
        private ExistingSession $existingSession,
    ) {
    }

    public function count(): int
    {
        if (!$this->existingSession->exists()) {
            return 0;
        }

        return \count($this->cart->items());
    }

    public function show(): CartView
    {
        if (!$this->existingSession->exists()) {
            return new CartView(items: [], total: 0, count: 0);
        }

        return $this->cart->show();
    }

    public function articleIds(): array
    {
        if (!$this->existingSession->exists()) {
            return [];
        }

        return array_map(
            callback: static fn (SessionCartItem $p): string => $p->articleId->toRfc4122(),
            array: $this->cart->items(),
        );
    }

    public function add(Uuid $articleId): AddToCartResult
    {
        return $this->cart->add($articleId);
    }

    public function remove(Uuid $articleId): bool
    {
        if (!$this->existingSession->exists()) {
            return false;
        }

        return $this->cart->remove($articleId);
    }

    public function clear(): void
    {
        if ($this->existingSession->exists()) {
            $this->cart->clear();
        }
    }
}
