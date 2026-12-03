<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Article\ArticleCondition;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\Order;
use App\Entity\ProductAttribute;
use App\Entity\ProductVersion;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates an article via the real constructor and the business methods of the entity.
 *
 * @extends PersistentObjectFactory<Article>
 */
final class ArticleFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Article::class;
    }

    public function deleted(\DateTimeImmutable $deletedAt = new \DateTimeImmutable('2026-01-01 00:00:00')): static
    {
        return $this->with(['deletedAt' => $deletedAt]);
    }

    /** Sold article; without an argument a completed order (without customer) is created. */
    public function sold(?Order $order = null, ?\DateTimeImmutable $at = null): static
    {
        return $this->afterInstantiate(function (Article $article) use ($order, $at): void {
            $order ??= OrderFactory::new()->completed()->create();
            $article->markSold($order, $at ?? \DateTimeImmutable::createFromInterface($this->clock->now()));
        });
    }

    /** Reserved article; without an argument a new running order reserves it until the order expires. */
    public function reserved(?Order $order = null, ?\DateTimeImmutable $until = null): static
    {
        return $this->afterInstantiate(static function (Article $article) use ($order, $until): void {
            $order ??= OrderFactory::new()->inProgress($until)->create();
            $article->reserve($order, $until ?? $order->getExpiresAt());
        });
    }

    public function withAttributeValue(ProductAttribute $productAttribute, int|string $value): static
    {
        return $this->afterInstantiate(static function (Article $article) use ($productAttribute, $value): void {
            $article->setAttributeValue($productAttribute, $value, $article->getUpdatedAt());
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'productVersion' => ProductVersionFactory::new(),
            'color' => ColorFactory::new(),
            'condition' => ArticleCondition::Good,
            'price' => self::faker()->numberBetween(100, 200000),
            'description' => self::faker()->sentence(),
            'listedAt' => \DateTimeImmutable::createFromInterface($this->clock->now()),
            'deletedAt' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Article {
            $productVersion = $attributes['productVersion'];
            $color = $attributes['color'];
            $condition = $attributes['condition'];
            $listedAt = $attributes['listedAt'];
            $deletedAt = $attributes['deletedAt'];
            \assert(
                $productVersion instanceof ProductVersion
                    && $color instanceof Color
                    && $condition instanceof ArticleCondition,
            );
            \assert($listedAt instanceof \DateTimeImmutable);
            \assert($deletedAt === null || $deletedAt instanceof \DateTimeImmutable);
            $article = new Article(
                $productVersion,
                $color,
                $condition,
                (int) $attributes['price'],
                (string) $attributes['description'],
                $listedAt,
            );

            if ($deletedAt !== null) {
                $article->markDeleted($deletedAt);
            }

            return $article;
        });
    }
}
