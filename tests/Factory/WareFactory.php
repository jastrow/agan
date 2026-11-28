<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Bestellung;
use App\Entity\Eigenschaft;
use App\Entity\Farbe;
use App\Entity\Version;
use App\Entity\Ware;
use App\Ware\Zustand;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Ware über den echten Konstruktor und die Fachmethoden der Entity.
 *
 * @extends PersistentObjectFactory<Ware>
 */
final class WareFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Ware::class;
    }

    public function geloescht(\DateTimeImmutable $geloeschtAm = new \DateTimeImmutable('2026-01-01 00:00:00')): static
    {
        return $this->with(['geloeschtAm' => $geloeschtAm]);
    }

    /** Verkaufte Ware; ohne Angabe wird eine abgeschlossene Bestellung (ohne Customer) angelegt. */
    public function verkauft(?Bestellung $bestellung = null, ?\DateTimeImmutable $am = null): static
    {
        return $this->afterInstantiate(function (Ware $ware) use ($bestellung, $am): void {
            $bestellung ??= BestellungFactory::new()->bestellt()->create();
            $ware->verkaufen($bestellung, $am ?? \DateTimeImmutable::createFromInterface($this->clock->now()));
        });
    }

    /** Gesperrte Ware; ohne Angabe sperrt eine neue laufende Bestellung bis zu deren Ablauf. */
    public function gesperrt(?Bestellung $bestellung = null, ?\DateTimeImmutable $bis = null): static
    {
        return $this->afterInstantiate(static function (Ware $ware) use ($bestellung, $bis): void {
            $bestellung ??= BestellungFactory::new()->laufend($bis)->create();
            $ware->sperren($bestellung, $bis ?? $bestellung->getLaeuftAbAm());
        });
    }

    public function mitEigenschaftswert(Eigenschaft $eigenschaft, int|string $wert): static
    {
        return $this->afterInstantiate(static function (Ware $ware) use ($eigenschaft, $wert): void {
            $ware->setzeEigenschaftswert($eigenschaft, $wert, $ware->getGeaendertAm());
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'version' => VersionFactory::new(),
            'farbe' => FarbeFactory::new(),
            'zustand' => Zustand::Gut,
            'preis' => self::faker()->numberBetween(100, 200000),
            'beschreibung' => self::faker()->sentence(),
            'eingestelltAm' => \DateTimeImmutable::createFromInterface($this->clock->now()),
            'geloeschtAm' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Ware {
            $version = $attributes['version'];
            $farbe = $attributes['farbe'];
            $zustand = $attributes['zustand'];
            $eingestelltAm = $attributes['eingestelltAm'];
            $geloeschtAm = $attributes['geloeschtAm'];
            \assert($version instanceof Version && $farbe instanceof Farbe && $zustand instanceof Zustand);
            \assert($eingestelltAm instanceof \DateTimeImmutable);
            \assert($geloeschtAm === null || $geloeschtAm instanceof \DateTimeImmutable);
            $ware = new Ware(
                $version,
                $farbe,
                $zustand,
                (int) $attributes['preis'],
                (string) $attributes['beschreibung'],
                $eingestelltAm,
            );

            if ($geloeschtAm !== null) {
                $ware->loeschen($geloeschtAm);
            }

            return $ware;
        });
    }
}
