<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Eigenschaft;
use App\Entity\Eigenschaftswert;
use App\Entity\Ware;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Eigenschaftswert über Ware::setzeEigenschaftswert (einziger fachlicher Weg).
 * Ohne Angabe wird eine Text-Eigenschaft des Warentyps der Ware angelegt.
 *
 * @extends PersistentObjectFactory<Eigenschaftswert>
 */
final class EigenschaftswertFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Eigenschaftswert::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'ware' => WareFactory::new(),
            'eigenschaft' => null,
            'wert' => self::faker()->word(),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Eigenschaftswert {
            $ware = $attributes['ware'];
            $eigenschaft = $attributes['eigenschaft'];
            $wert = $attributes['wert'];
            \assert($ware instanceof Ware);
            \assert($eigenschaft === null || $eigenschaft instanceof Eigenschaft);
            \assert(\is_int($wert) || \is_string($wert));
            $eigenschaft ??= EigenschaftFactory::createOne(['warentyp' => $ware->getWarentyp()]);

            $ware->setzeEigenschaftswert($eigenschaft, $wert, $ware->getGeaendertAm());
            $erzeugt = $ware->getEigenschaftswerte()->filter(
                static fn (Eigenschaftswert $w): bool => $w->getEigenschaft() === $eigenschaft,
            )->first();

            return $erzeugt instanceof Eigenschaftswert ? $erzeugt : throw new \LogicException('Wert nicht erzeugt.');
        });
    }
}
