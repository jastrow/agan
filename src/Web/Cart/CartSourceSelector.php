<?php

declare(strict_types=1);

namespace App\Web\Cart;

use App\Cart\CustomerCart;
use App\Entity\Customer;
use Symfony\Bundle\SecurityBundle\Security;

/** Selects the cart source of the web UI depending on login. */
final readonly class CartSourceSelector
{
    public function __construct(
        private Security $security,
        private GuestCartSource $guest,
        private CustomerCart $customerCart,
    ) {
    }

    public function getCurrent(): CartSource
    {
        $user = $this->security->getUser();
        if ($user instanceof Customer) {
            return new CustomerCartSource($this->customerCart, $user);
        }

        return $this->guest;
    }
}
