<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

use App\Entity\Customer;
use App\Warenkorb\CustomerWarenkorb;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Wählt je nach Anmeldung die Warenkorb-Quelle der Weboberfläche.
 */
final readonly class WarenkorbQuelleWahl
{
    public function __construct(
        private Security $security,
        private GastWarenkorbQuelle $gast,
        private CustomerWarenkorb $customerWarenkorb,
    ) {
    }

    public function aktuelle(): WarenkorbQuelle
    {
        $user = $this->security->getUser();
        if ($user instanceof Customer) {
            return new CustomerWarenkorbQuelle($this->customerWarenkorb, $user);
        }

        return $this->gast;
    }
}
