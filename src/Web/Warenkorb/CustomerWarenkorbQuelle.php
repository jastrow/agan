<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

use App\Entity\Customer;
use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use App\Warenkorb\CustomerWarenkorb;
use App\Warenkorb\Hinzufuegeergebnis;
use Symfony\Component\Uid\Uuid;

/**
 * Datenbank-Warenkorb des angemeldeten Customers.
 */
final readonly class CustomerWarenkorbQuelle implements WarenkorbQuelle
{
    public function __construct(
        private CustomerWarenkorb $warenkorb,
        private Customer $customer,
    ) {
    }

    public function anzahl(): int
    {
        return $this->warenkorb->anzahl($this->customer);
    }

    public function anzeigen(): WarenkorbAnsicht
    {
        return $this->warenkorb->anzeigen($this->customer);
    }

    public function wareIds(): array
    {
        return array_map(
            callback: static fn (Uuid $id): string => $id->toRfc4122(),
            array: $this->warenkorb->wareIds($this->customer),
        );
    }

    public function hinzufuegen(Uuid $wareId): Hinzufuegeergebnis
    {
        return $this->warenkorb->hinzufuegen($this->customer, $wareId);
    }

    public function entfernen(Uuid $wareId): bool
    {
        return $this->warenkorb->entferneWare($this->customer, $wareId);
    }

    public function leeren(): void
    {
        $this->warenkorb->leeren($this->customer);
    }
}
