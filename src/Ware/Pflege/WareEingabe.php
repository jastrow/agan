<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Ware\Zustand;

/**
 * Eingabe zum Anlegen oder Ändern einer Ware, unabhängig vom Eingabeweg (API, Web).
 */
final readonly class WareEingabe
{
    /**
     * @param int                           $preis            in Cent
     * @param list<EigenschaftswertEingabe> $eigenschaftswerte
     */
    public function __construct(
        public string $versionId,
        public string $farbeId,
        public Zustand $zustand,
        public int $preis,
        public string $beschreibung,
        public array $eigenschaftswerte = [],
    ) {
    }
}
