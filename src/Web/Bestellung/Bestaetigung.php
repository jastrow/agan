<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Entity\Bestellposition;
use App\Entity\Bestellung;

/**
 * Daten der Bestätigungsseite, nur Skalare, damit sie als Flash in der Session liegen können.
 *
 * @phpstan-type PositionDaten array{bezeichnung: string, details: string, preis: int}
 */
final readonly class Bestaetigung
{
    /**
     * @param list<PositionDaten> $positionen
     */
    public function __construct(
        public int $summe,
        public array $positionen,
    ) {
    }

    public static function ausBestellung(Bestellung $bestellung): self
    {
        $positionen = array_map(
            callback: static function (Bestellposition $position): array {
                $ware = $position->getWare();

                return [
                    'bezeichnung' => $ware->getHersteller()->getName() . ' ' . $ware->getModell()->getName() . ' '
                        . $ware->getVersion()->getName(),
                    'details' => $ware->getFarbe()->getName() . ', ' . $ware->getZustand()->label(),
                    'preis' => $position->getPreis(),
                ];
            },
            array: array_values($bestellung->getPositionen()->toArray()),
        );

        return new self(summe: $bestellung->getSumme(), positionen: $positionen);
    }

    /**
     * @return array{summe: int, positionen: list<PositionDaten>}
     */
    public function alsArray(): array
    {
        return ['summe' => $this->summe, 'positionen' => $this->positionen];
    }

    public static function ausArray(mixed $daten): ?self
    {
        if (!is_array($daten) || !is_int($daten['summe'] ?? null) || !is_array($daten['positionen'] ?? null)) {
            return null;
        }

        $positionen = [];
        foreach ($daten['positionen'] as $position) {
            if (
                !is_array($position)
                || !is_string($position['bezeichnung'] ?? null)
                || !is_string($position['details'] ?? null)
                || !is_int($position['preis'] ?? null)
            ) {
                return null;
            }
            $positionen[] = [
                'bezeichnung' => $position['bezeichnung'],
                'details' => $position['details'],
                'preis' => $position['preis'],
            ];
        }

        return new self(summe: $daten['summe'], positionen: $positionen);
    }
}
