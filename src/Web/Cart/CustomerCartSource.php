<?php

declare(strict_types=1);

namespace App\Web\Cart;

use App\Cart\AddToCartResult;
use App\Cart\CustomerCart;
use App\Cart\View\CartView;
use App\Entity\Customer;
use Symfony\Component\Uid\Uuid;

/** Database cart of the logged-in customer. */
final readonly class CustomerCartSource implements CartSource
{
    public function __construct(
        private CustomerCart $cart,
        private Customer $customer,
    ) {
    }

    public function count(): int
    {
        return $this->cart->count($this->customer);
    }

    public function show(): CartView
    {
        return $this->cart->show($this->customer);
    }

    public function articleIds(): array
    {
        return array_map(
            callback: static fn (Uuid $id): string => $id->toRfc4122(),
            array: $this->cart->articleIds($this->customer),
        );
    }

    public function add(Uuid $articleId): AddToCartResult
    {
        return $this->cart->add($this->customer, $articleId);
    }

    public function remove(Uuid $articleId): bool
    {
        return $this->cart->removeArticle($this->customer, $articleId);
    }

    public function clear(): void
    {
        $this->cart->clear($this->customer);
    }
}
