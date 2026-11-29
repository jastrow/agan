<?php

declare(strict_types=1);

namespace App\Twig;

use App\Web\Warenkorb\WarenkorbAktionen;
use Twig\Attribute\AsTwigFunction;

final readonly class WarenkorbFunktionen
{
    public function __construct(private WarenkorbAktionen $aktionen)
    {
    }

    /** Anzahl Positionen im Gast-Warenkorb; ohne Session 0, ohne eine zu starten. */
    #[AsTwigFunction('warenkorb_anzahl')]
    public function warenkorbAnzahl(): int
    {
        return $this->aktionen->anzahl();
    }
}
