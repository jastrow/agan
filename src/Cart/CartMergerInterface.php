<?php

declare(strict_types=1);

namespace App\Cart;

use App\Entity\Customer;

interface CartMergerInterface
{
    /** @param list<SessionCartItem> $items in session order */
    public function merge(Customer $customer, array $items): CartMergeResult;
}
