<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Manufacturer;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates a manufacturer via the real constructor and the business methods of the entity.
 *
 * @extends PersistentObjectFactory<Manufacturer>
 */
final class ManufacturerFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Manufacturer::class;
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
            'deletedAt' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Manufacturer {
            $deletedAt = $attributes['deletedAt'];
            \assert($deletedAt === null || $deletedAt instanceof \DateTimeImmutable);
            $entity = new Manufacturer((string) $attributes['name']);

            if ($deletedAt !== null) {
                $entity->markDeleted($deletedAt);
            }

            return $entity;
        });
    }
}
