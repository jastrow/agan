<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Article;
use App\Entity\Cart;
use App\Entity\CartItem;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates items via `Cart::add()`.
 *
 * @extends PersistentObjectFactory<CartItem>
 */
final class CartItemFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return CartItem::class;
    }

    public function forCart(Cart $cart): static
    {
        return $this->with(['cart' => $cart]);
    }

    public function withSnapshot(int $priceSnapshot): static
    {
        return $this->with(['priceSnapshot' => $priceSnapshot]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'cart' => CartFactory::new(),
            'article' => ArticleFactory::new(),
            'priceSnapshot' => null,
            'addedAt' => \DateTimeImmutable::createFromInterface($this->clock->now()),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): CartItem {
            $cart = $attributes['cart'];
            $article = $attributes['article'];
            $snapshot = $attributes['priceSnapshot'];
            $at = $attributes['addedAt'];
            \assert($cart instanceof Cart && $article instanceof Article && $at instanceof \DateTimeImmutable);
            \assert($snapshot === null || \is_int($snapshot));

            return $cart->add($article, $snapshot ?? $article->getPrice(), $at);
        });
    }
}
