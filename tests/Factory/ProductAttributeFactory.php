<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Article\ProductAttributeDataType;
use App\Entity\ProductAttribute;
use App\Entity\ProductType;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates a product attribute via the real constructor and the business methods of the entity.
 *
 * @extends PersistentObjectFactory<ProductAttribute>
 */
final class ProductAttributeFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ProductAttribute::class;
    }

    public function deleted(\DateTimeImmutable $deletedAt = new \DateTimeImmutable('2026-01-01 00:00:00')): static
    {
        return $this->with(['deletedAt' => $deletedAt]);
    }

    public function required(): static
    {
        return $this->with(['required' => true]);
    }

    public function integer(?string $unit = null): static
    {
        return $this->with(['dataType' => ProductAttributeDataType::Integer, 'unit' => $unit]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->words(3, true),
            'productType' => ProductTypeFactory::new(),
            'dataType' => ProductAttributeDataType::Text,
            'unit' => null,
            'required' => false,
            'deletedAt' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): ProductAttribute {
            $productType = $attributes['productType'];
            $dataType = $attributes['dataType'];
            $unit = $attributes['unit'];
            \assert($productType instanceof ProductType && $dataType instanceof ProductAttributeDataType);
            \assert($unit === null || \is_string($unit));
            $deletedAt = $attributes['deletedAt'];
            \assert($deletedAt === null || $deletedAt instanceof \DateTimeImmutable);
            $entity = new ProductAttribute(
                $productType,
                (string) $attributes['name'],
                $dataType,
                $unit,
                $attributes['required'] === true,
            );

            if ($deletedAt !== null) {
                $entity->markDeleted($deletedAt);
            }

            return $entity;
        });
    }
}
