<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Ware;
use App\Entity\Warenkorb;
use App\Entity\Warenkorbposition;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Positionen über `Warenkorb::hinzufuegen()`.
 *
 * @extends PersistentObjectFactory<Warenkorbposition>
 */
final class WarenkorbpositionFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Warenkorbposition::class;
    }

    public function fuer(Warenkorb $warenkorb): static
    {
        return $this->with(['warenkorb' => $warenkorb]);
    }

    public function mitSnapshot(int $preisSnapshot): static
    {
        return $this->with(['preisSnapshot' => $preisSnapshot]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'warenkorb' => WarenkorbFactory::new(),
            'ware' => WareFactory::new(),
            'preisSnapshot' => null,
            'hinzugefuegtAm' => \DateTimeImmutable::createFromInterface($this->clock->now()),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Warenkorbposition {
            $warenkorb = $attributes['warenkorb'];
            $ware = $attributes['ware'];
            $snapshot = $attributes['preisSnapshot'];
            $am = $attributes['hinzugefuegtAm'];
            \assert($warenkorb instanceof Warenkorb && $ware instanceof Ware && $am instanceof \DateTimeImmutable);
            \assert($snapshot === null || \is_int($snapshot));

            return $warenkorb->hinzufuegen($ware, $snapshot ?? $ware->getPreis(), $am);
        });
    }
}
