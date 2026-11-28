<?php

declare(strict_types=1);

namespace App\Warenkorb\Ansicht;

final readonly class WarenkorbAnsicht
{
    /**
     * @param list<PositionsAnsicht> $positionen
     * @param int $summe Cent, nur Snapshots verfügbarer Positionen
     */
    public function __construct(
        public array $positionen,
        public int $summe,
        public int $anzahl,
    ) {
    }
}
