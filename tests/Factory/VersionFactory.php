<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Version;
use App\Entity\Modell;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Version über den echten Konstruktor und die Fachmethoden der Entity.
 *
 * @extends PersistentObjectFactory<Version>
 */
final class VersionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Version::class;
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
            'modell' => ModellFactory::new(),
            'geloeschtAm' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Version {
            $modell = $attributes['modell'];
            \assert($modell instanceof Modell);
            $geloeschtAm = $attributes['geloeschtAm'];
            \assert($geloeschtAm === null || $geloeschtAm instanceof \DateTimeImmutable);
            $entity = new Version($modell, (string) $attributes['name']);

            if ($geloeschtAm !== null) {
                $entity->loeschen($geloeschtAm);
            }

            return $entity;
        });
    }
}
