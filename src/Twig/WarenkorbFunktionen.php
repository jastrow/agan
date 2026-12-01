<?php

declare(strict_types=1);

namespace App\Twig;

use App\Web\Bestellung\BestellQuelleWahl;
use App\Web\Warenkorb\WarenkorbAktionen;
use Twig\Attribute\AsTwigFunction;

final readonly class WarenkorbFunktionen
{
    public function __construct(
        private WarenkorbAktionen $aktionen,
        private BestellQuelleWahl $bestellQuelleWahl,
    ) {
    }

    /** Anzahl Positionen im Gast-Warenkorb; ohne Session 0, ohne eine zu starten. */
    #[AsTwigFunction('warenkorb_anzahl')]
    public function warenkorbAnzahl(): int
    {
        return $this->aktionen->anzahl();
    }

    /** Läuft eine Bestellung des aktuellen Käufers? Gast ohne Session: false, ohne eine zu starten. */
    #[AsTwigFunction('bestellung_laeuft')]
    public function bestellungLaeuft(): bool
    {
        return $this->bestellQuelleWahl->aktuelle()->laeuft();
    }
}
