<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Eigenschaft;
use App\Entity\Warentyp;
use App\Ware\EigenschaftDatentyp;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Eigenschaft über den echten Konstruktor und die Fachmethoden der Entity.
 *
 * @extends PersistentObjectFactory<Eigenschaft>
 */
final class EigenschaftFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Eigenschaft::class;
    }

    public function geloescht(\DateTimeImmutable $geloeschtAm = new \DateTimeImmutable('2026-01-01 00:00:00')): static
    {
        return $this->with(['geloeschtAm' => $geloeschtAm]);
    }

    public function pflicht(): static
    {
        return $this->with(['pflicht' => true]);
    }

    public function ganzzahl(?string $einheit = null): static
    {
        return $this->with(['datentyp' => EigenschaftDatentyp::Ganzzahl, 'einheit' => $einheit]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->words(3, true),
            'warentyp' => WarentypFactory::new(),
            'datentyp' => EigenschaftDatentyp::Text,
            'einheit' => null,
            'pflicht' => false,
            'geloeschtAm' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Eigenschaft {
            $warentyp = $attributes['warentyp'];
            $datentyp = $attributes['datentyp'];
            $einheit = $attributes['einheit'];
            \assert($warentyp instanceof Warentyp && $datentyp instanceof EigenschaftDatentyp);
            \assert($einheit === null || \is_string($einheit));
            $geloeschtAm = $attributes['geloeschtAm'];
            \assert($geloeschtAm === null || $geloeschtAm instanceof \DateTimeImmutable);
            $entity = new Eigenschaft(
                $warentyp,
                (string) $attributes['name'],
                $datentyp,
                $einheit,
                $attributes['pflicht'] === true,
            );

            if ($geloeschtAm !== null) {
                $entity->loeschen($geloeschtAm);
            }

            return $entity;
        });
    }
}
