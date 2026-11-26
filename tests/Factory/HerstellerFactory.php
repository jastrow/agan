<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Hersteller;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Hersteller über den echten Konstruktor und die Fachmethoden der Entity.
 *
 * @extends PersistentObjectFactory<Hersteller>
 */
final class HerstellerFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Hersteller::class;
    }

    public function geloescht(\DateTimeImmutable $geloeschtAm = new \DateTimeImmutable('2026-01-01 00:00:00')): static
    {
        return $this->with(['geloeschtAm' => $geloeschtAm]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->words(3, true),
            'geloeschtAm' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Hersteller {
            $geloeschtAm = $attributes['geloeschtAm'];
            \assert($geloeschtAm === null || $geloeschtAm instanceof \DateTimeImmutable);
            $entity = new Hersteller((string) $attributes['name']);

            if ($geloeschtAm !== null) {
                $entity->loeschen($geloeschtAm);
            }

            return $entity;
        });
    }
}
