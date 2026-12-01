<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Bestellung\BestellDrosselung;
use App\Bestellung\CustomerBestellung;
use App\Entity\Bestellung;
use App\Entity\Customer;
use App\Repository\BestellungRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * Laufende Bestellung des angemeldeten Customers aus der Datenbank (nur die eigene).
 */
final readonly class CustomerBestellQuelle implements BestellQuelle
{
    public function __construct(
        private CustomerBestellung $bestellung,
        private BestellungRepository $repository,
        private ClockInterface $clock,
        private Customer $customer,
    ) {
    }

    public function lage(): BestellLage
    {
        $id = $this->laufendeId();
        $bestellung = $id === null ? null : $this->repository->findMitPositionenUndWaren($id);
        if ($bestellung === null) {
            return new BestellLage(BestellZustand::Keine);
        }

        return BestellLage::ausBestellung($bestellung, \DateTimeImmutable::createFromInterface($this->clock->now()));
    }

    public function laeuft(): bool
    {
        return $this->lage()->zustand === BestellZustand::Laeuft;
    }

    public function laufendeId(): ?Uuid
    {
        return $this->repository->findLaufendeIdFuerCustomer($this->customer);
    }

    public function starten(): Bestellung
    {
        return $this->bestellung->starten($this->customer);
    }

    public function abschliessen(Uuid $id): Bestellung
    {
        return $this->bestellung->abschliessen($this->customer, $id);
    }

    public function abbrechen(Uuid $id): void
    {
        $this->bestellung->abbrechen($this->customer, $id);
    }

    public function vergessen(): void
    {
    }

    public function drosselSchluessel(Request $request): string
    {
        return BestellDrosselung::schluesselFuerCustomer($this->customer);
    }
}
