<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Article;
use App\Entity\Cart;
use App\Entity\Customer;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates a cart via the real constructor and `add()`.
 *
 * @extends PersistentObjectFactory<Cart>
 */
final class CartFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Cart::class;
    }

    public function forCustomer(Customer $customer): static
    {
        return $this->with(['customer' => $customer]);
    }

    public function withArticles(Article ...$articles): static
    {
        return $this->with(['articles' => $articles]);
    }

    /** Fixed price snapshot for all items added via `withArticles()` (otherwise the current article price). */
    public function withSnapshot(int $priceSnapshot): static
    {
        return $this->with(['snapshot' => $priceSnapshot]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'customer' => CustomerFactory::new(),
            'createdAt' => \DateTimeImmutable::createFromInterface($this->clock->now()),
            'articles' => [],
            'snapshot' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Cart {
            $customer = $attributes['customer'];
            $createdAt = $attributes['createdAt'];
            $articles = $attributes['articles'];
            $snapshot = $attributes['snapshot'];
            \assert($customer instanceof Customer && $createdAt instanceof \DateTimeImmutable);
            \assert(\is_array($articles));
            \assert($snapshot === null || \is_int($snapshot));

            $cart = new Cart($customer, $createdAt);
            foreach ($articles as $article) {
                \assert($article instanceof Article);
                $cart->add($article, $snapshot ?? $article->getPrice(), $createdAt);
            }

            return $cart;
        });
    }
}
