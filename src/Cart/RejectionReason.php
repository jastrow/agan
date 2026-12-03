<?php

declare(strict_types=1);

namespace App\Cart;

/** Why an article was not put into the cart (e.g. in the merge result at login). */
enum RejectionReason: string
{
    case NotFound = 'nicht_gefunden';
    case Sold = 'verkauft';
    case LimitReached = 'limit';
}
