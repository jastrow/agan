<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Entity\Bestellung;

/** Zustand der Gast-Bestellung dieser Session; die Bestellung ist außer bei `Keine` gesetzt. */
final readonly class BestellLage
{
    public function __construct(
        public BestellZustand $zustand,
        public ?Bestellung $bestellung = null,
    ) {
    }
}
