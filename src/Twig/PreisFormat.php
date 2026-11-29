<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

final readonly class PreisFormat
{
    /** Formatiert einen Preis in Cent als „1.234,56 €“ (ganzzahlig, ohne Gleitkomma). */
    #[AsTwigFilter('preis')]
    public function preis(int $cent): string
    {
        $betrag = abs($cent);
        $euro = number_format(intdiv($betrag, 100), 0, ',', '.');

        return sprintf('%s%s,%02d €', $cent < 0 ? '-' : '', $euro, $betrag % 100);
    }
}
