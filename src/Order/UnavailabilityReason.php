<?php

declare(strict_types=1);

namespace App\Order;

enum UnavailabilityReason: string
{
    case Unknown = 'unknown';
    case Deleted = 'deleted';
    case Sold = 'sold';
    case Reserved = 'reserved';
}
