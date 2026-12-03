<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Entity\Customer;
use App\Order\CustomerOrderFlow;
use App\Repository\OrderRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;

/** Selects the order source of the web UI depending on login. */
final readonly class OrderSourceSelector
{
    public function __construct(
        private Security $security,
        private GuestOrderSource $guest,
        private CustomerOrderFlow $customerOrderFlow,
        private OrderRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    public function getCurrent(): OrderSource
    {
        $user = $this->security->getUser();
        if ($user instanceof Customer) {
            return new CustomerOrderSource($this->customerOrderFlow, $this->repository, $this->clock, $user);
        }

        return $this->guest;
    }
}
