<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

final readonly class PriceFormat
{
    /** Formats a price in cents as "1.234,56 €" (integer-based, no floating point). */
    #[AsTwigFilter('price')]
    public function price(int $cents): string
    {
        $amount = abs($cents);
        $euro = number_format(
            num: intdiv(num1: $amount, num2: 100),
            decimals: 0,
            decimal_separator: ',',
            thousands_separator: '.',
        );

        return sprintf('%s%s,%02d €', $cents < 0 ? '-' : '', $euro, $amount % 100);
    }
}
