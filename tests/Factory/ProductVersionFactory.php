<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\ProductModel;
use App\Entity\ProductVersion;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates a version via the real constructor and the business methods of the entity.
 *
 * @extends PersistentObjectFactory<ProductVersion>
 */
final class ProductVersionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ProductVersion::class;
    }

    public function deleted(\DateTimeImmutable $deletedAt = new \DateTimeImmutable('2026-01-01 00:00:00')): static
    {
        return $this->with(['deletedAt' => $deletedAt]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->words(3, true),
            'productModel' => ProductModelFactory::new(),
            'deletedAt' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): ProductVersion {
            $productModel = $attributes['productModel'];
            \assert($productModel instanceof ProductModel);
            $deletedAt = $attributes['deletedAt'];
            \assert($deletedAt === null || $deletedAt instanceof \DateTimeImmutable);
            $entity = new ProductVersion($productModel, (string) $attributes['name']);

            if ($deletedAt !== null) {
                $entity->markDeleted($deletedAt);
            }

            return $entity;
        });
    }
}
