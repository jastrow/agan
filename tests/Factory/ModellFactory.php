<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Modell;
use App\Entity\Hersteller;
use App\Entity\Warentyp;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Modell über den echten Konstruktor und die Fachmethoden der Entity.
 *
 * @extends PersistentObjectFactory<Modell>
 */
final class ModellFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Modell::class;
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
            'hersteller' => HerstellerFactory::new(),
            'warentyp' => WarentypFactory::new(),
            'geloeschtAm' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Modell {
            $hersteller = $attributes['hersteller'];
            $warentyp = $attributes['warentyp'];
            \assert($hersteller instanceof Hersteller && $warentyp instanceof Warentyp);
            $geloeschtAm = $attributes['geloeschtAm'];
            \assert($geloeschtAm === null || $geloeschtAm instanceof \DateTimeImmutable);
            $entity = new Modell($hersteller, $warentyp, (string) $attributes['name']);

            if ($geloeschtAm !== null) {
                $entity->loeschen($geloeschtAm);
            }

            return $entity;
        });
    }
}
