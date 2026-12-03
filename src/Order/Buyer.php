<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Customer;
use App\Entity\Order;
use Symfony\Component\Uid\Uuid;

/** Who orders: a logged-in customer or a guest who finds their order again via the ID in the session. */
final readonly class Buyer
{
    private function __construct(
        private ?Customer $customer,
        private ?Uuid $orderIdFromSession,
    ) {
    }

    public static function customer(Customer $customer): self
    {
        return new self(customer: $customer, orderIdFromSession: null);
    }

    public static function guest(?Uuid $orderIdFromSession): self
    {
        return new self(customer: null, orderIdFromSession: $orderIdFromSession);
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function getOrderIdFromSession(): ?Uuid
    {
        return $this->orderIdFromSession;
    }

    public function mayAccess(Order $order): bool
    {
        if ($this->customer !== null) {
            return $order->getCustomer()?->getId()->equals($this->customer->getId()) === true;
        }

        return $order->getCustomer() === null
            && $this->orderIdFromSession !== null
            && $order->getId()->equals($this->orderIdFromSession);
    }
}
