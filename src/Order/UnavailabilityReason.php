<?php

declare(strict_types=1);

namespace App\Order;

enum UnavailabilityReason: string
{
    case Unknown = 'unbekannt';
    case Deleted = 'geloescht';
    case Sold = 'verkauft';
    case Reserved = 'gesperrt';
}
