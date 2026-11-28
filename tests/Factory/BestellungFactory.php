<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Bestellung;
use App\Entity\Customer;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Bestellung über den echten Konstruktor und die Fachmethoden der Entity.
 *
 * @extends PersistentObjectFactory<Bestellung>
 */
final class BestellungFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Bestellung::class;
    }

    public function fuer(Customer $customer): static
    {
        return $this->with(['customer' => $customer]);
    }

    /** Laufende Bestellung (`in_bestellung`), die zum Zeitpunkt `$bis` abläuft (Standard: jetzt + Sperrdauer). */
    public function laufend(?\DateTimeImmutable $bis = null): static
    {
        if ($bis === null) {
            return $this;
        }

        return $this->with(['erstelltAm' => $bis->sub(new \DateInterval(Bestellung::SPERRDAUER))]);
    }

    public function bestellt(): static
    {
        return $this->afterInstantiate(function (Bestellung $bestellung): void {
            $bestellung->abschliessen(\DateTimeImmutable::createFromInterface($this->clock->now()));
        });
    }

    public function abgebrochen(): static
    {
        return $this->afterInstantiate(function (Bestellung $bestellung): void {
            $bestellung->abbrechen(\DateTimeImmutable::createFromInterface($this->clock->now()));
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'customer' => null,
            'erstelltAm' => \DateTimeImmutable::createFromInterface($this->clock->now()),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Bestellung {
            $customer = $attributes['customer'];
            $erstelltAm = $attributes['erstelltAm'];
            \assert($customer === null || $customer instanceof Customer);
            \assert($erstelltAm instanceof \DateTimeImmutable);

            return new Bestellung($customer, $erstelltAm);
        });
    }
}
