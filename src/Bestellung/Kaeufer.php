<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Entity\Bestellung;
use App\Entity\Customer;
use Symfony\Component\Uid\Uuid;

/**
 * Wer bestellt: ein angemeldeter Customer oder ein Gast, der seine Bestellung über die ID in der Session wiederfindet.
 */
final readonly class Kaeufer
{
    private function __construct(
        private ?Customer $customer,
        private ?Uuid $bestellIdAusSession,
    ) {
    }

    public static function customer(Customer $customer): self
    {
        return new self(customer: $customer, bestellIdAusSession: null);
    }

    public static function gast(?Uuid $bestellIdAusSession): self
    {
        return new self(customer: null, bestellIdAusSession: $bestellIdAusSession);
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function getBestellIdAusSession(): ?Uuid
    {
        return $this->bestellIdAusSession;
    }

    public function darfZugreifen(Bestellung $bestellung): bool
    {
        if ($this->customer !== null) {
            return $bestellung->getCustomer()?->getId()->equals($this->customer->getId()) === true;
        }

        return $bestellung->getCustomer() === null
            && $this->bestellIdAusSession !== null
            && $bestellung->getId()->equals($this->bestellIdAusSession);
    }
}
