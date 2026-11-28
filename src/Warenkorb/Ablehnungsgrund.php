<?php

declare(strict_types=1);

namespace App\Warenkorb;

/**
 * Warum eine Ware nicht in den Warenkorb gelegt wurde (z. B. im Ergebnis des Merge beim Login).
 */
enum Ablehnungsgrund: string
{
    case NichtGefunden = 'nicht_gefunden';
    case Verkauft = 'verkauft';
    case Limit = 'limit';
}
