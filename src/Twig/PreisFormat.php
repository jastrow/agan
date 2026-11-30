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
        $euro = number_format(
            num: intdiv(num1: $betrag, num2: 100),
            decimals: 0,
            decimal_separator: ',',
            thousands_separator: '.',
        );

        return sprintf('%s%s,%02d €', $cent < 0 ? '-' : '', $euro, $betrag % 100);
    }
}
