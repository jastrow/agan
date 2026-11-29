<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

/**
 * Ein Eigenschaftswert in der Eingabe für Waren: Eigenschaft-UUID und Wert (Zahl oder Text).
 */
final readonly class EigenschaftswertEingabe
{
    public function __construct(
        public string $eigenschaftId,
        public int|string $wert,
    ) {
    }
}
