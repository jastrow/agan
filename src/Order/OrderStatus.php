<?php

declare(strict_types=1);

namespace App\Order;

/** "Expired" is not a status but derived from `expiresAt`. */
enum OrderStatus: string
{
    case InProgress = 'in_bestellung';
    case Completed = 'bestellt';
    case Canceled = 'abgebrochen';
}
