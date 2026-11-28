<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Entity\Customer;

interface UebernahmeInterface
{
    /**
     * @param list<UebernahmePosition> $positionen in Session-Reihenfolge
     */
    public function uebernehmen(Customer $customer, array $positionen): Uebernahmeergebnis;
}
