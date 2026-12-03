<?php

declare(strict_types=1);

namespace App\Cart;

/** Why an article was not put into the cart (e.g. in the merge result at login). */
enum RejectionReason: string
{
    case NotFound = 'not_found';
    case Sold = 'sold';
    case LimitReached = 'limit_reached';
}
