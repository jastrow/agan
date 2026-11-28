<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Customer;
use App\Entity\Ware;
use App\Entity\Warenkorb;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Warenkorb über den echten Konstruktor und `hinzufuegen()`.
 *
 * @extends PersistentObjectFactory<Warenkorb>
 */
final class WarenkorbFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Warenkorb::class;
    }

    public function fuer(Customer $customer): static
    {
        return $this->with(['customer' => $customer]);
    }

    public function mitWaren(Ware ...$waren): static
    {
        return $this->with(['waren' => $waren]);
    }

    /** Fester Preis-Snapshot für alle über `mitWaren()` hinzugefügten Positionen (sonst aktueller Warenpreis). */
    public function mitSnapshot(int $preisSnapshot): static
    {
        return $this->with(['snapshot' => $preisSnapshot]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'customer' => CustomerFactory::new(),
            'angelegtAm' => \DateTimeImmutable::createFromInterface($this->clock->now()),
            'waren' => [],
            'snapshot' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Warenkorb {
            $customer = $attributes['customer'];
            $angelegtAm = $attributes['angelegtAm'];
            $waren = $attributes['waren'];
            $snapshot = $attributes['snapshot'];
            \assert($customer instanceof Customer && $angelegtAm instanceof \DateTimeImmutable);
            \assert(\is_array($waren));
            \assert($snapshot === null || \is_int($snapshot));

            $warenkorb = new Warenkorb($customer, $angelegtAm);
            foreach ($waren as $ware) {
                \assert($ware instanceof Ware);
                $warenkorb->hinzufuegen($ware, $snapshot ?? $ware->getPreis(), $angelegtAm);
            }

            return $warenkorb;
        });
    }
}
