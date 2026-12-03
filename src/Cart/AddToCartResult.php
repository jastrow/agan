<?php

declare(strict_types=1);

namespace App\Cart;

enum AddToCartResult
{
    case Added;
    case AlreadyPresent;
}
