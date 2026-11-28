<?php

declare(strict_types=1);

namespace App\Bestellung;

use Symfony\Component\Uid\Uuid;

/** Eine Ware samt Preis-Snapshot aus dem Warenkorb. */
final readonly class Bestelleingabe
{
    public function __construct(
        public Uuid $wareId,
        public int $warenkorbPreis,
    ) {
    }
}
