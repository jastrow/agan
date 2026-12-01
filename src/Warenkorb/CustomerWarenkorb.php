<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Entity\Customer;
use App\Entity\Warenkorb;
use App\Repository\BestellungRepository;
use App\Repository\WareRepository;
use App\Repository\WarenkorbRepository;
use App\Warenkorb\Ansicht\AnsichtBauer;
use App\Warenkorb\Ansicht\EigenerWarenkorb;
use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Warenkorb eines angemeldeten Customers (Datenbank).
 */
final readonly class CustomerWarenkorb
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WarenkorbRepository $warenkorbRepository,
        private WareRepository $wareRepository,
        private HinzufuegenRegel $regel,
        private ClockInterface $clock,
        private AnsichtBauer $ansichtBauer,
        private BestellungRepository $bestellungRepository,
    ) {
    }

    /**
     * @throws Exception\WareNichtGefunden
     * @throws \App\Ware\WareVerkauft
     * @throws Exception\WarenkorbVoll
     */
    public function hinzufuegen(Customer $customer, Uuid $wareId): Hinzufuegeergebnis
    {
        // Ablehnung erst nach der Transaktion werfen: eine Exception im Closure schließt den EntityManager.
        $ergebnis = $this->entityManager->wrapInTransaction(
            function () use ($customer, $wareId): Entscheidung {
                $warenkorb = $this->warenkorbRepository->findOderLegeAnGesperrt($customer);
                $ware = $this->wareRepository->findNachIds([$wareId])[$wareId->toRfc4122()] ?? null;

                $entscheidung = $this->regel->bewerte(
                    ware: $ware,
                    bereitsEnthalten: $warenkorb->enthaelt($wareId),
                    anzahl: $warenkorb->anzahlPositionen(),
                );
                if ($entscheidung === Entscheidung::Hinzufuegen) {
                    \assert($ware !== null);
                    $warenkorb->hinzufuegen(
                        ware: $ware,
                        preisSnapshot: $ware->getPreis(),
                        am: \DateTimeImmutable::createFromInterface($this->clock->now()),
                    );
                }

                return $entscheidung;
            },
        );

        $ergebnis->wirfFallsAbgelehnt();

        return $ergebnis === Entscheidung::BereitsVorhanden
            ? Hinzufuegeergebnis::BereitsVorhanden
            : Hinzufuegeergebnis::Neu;
    }

    /**
     * @return bool false, wenn die Position nicht zum Warenkorb des Customers gehört
     */
    public function entfernen(Customer $customer, Uuid $positionId): bool
    {
        $warenkorb = $this->warenkorbRepository->findFuerCustomer($customer);
        if ($warenkorb === null || !$warenkorb->entferne($positionId)) {
            return false;
        }

        $this->entityManager->flush();

        return true;
    }

    /** Anzahl der Positionen; legt keinen Warenkorb an. */
    public function anzahl(Customer $customer): int
    {
        return $this->warenkorbRepository->zaehleFuerCustomer($customer);
    }

    /**
     * Ware-IDs in Reihenfolge des Hinzufügens; legt keinen Warenkorb an.
     *
     * @return list<Uuid>
     */
    public function wareIds(Customer $customer): array
    {
        $ids = [];
        foreach ($this->warenkorbRepository->findFuerCustomer($customer)?->getPositionen() ?? [] as $position) {
            $ids[] = $position->getWare()->getId();
        }

        return $ids;
    }

    /**
     * @return bool false, wenn die Ware nicht im Warenkorb des Customers liegt
     */
    public function entferneWare(Customer $customer, Uuid $wareId): bool
    {
        $warenkorb = $this->warenkorbRepository->findFuerCustomer($customer);
        if ($warenkorb === null || !$warenkorb->enthaelt($wareId)) {
            return false;
        }

        $warenkorb->entferneWaren([$wareId]);
        $this->entityManager->flush();

        return true;
    }

    public function leeren(Customer $customer): void
    {
        $this->warenkorbRepository->leereFuerCustomer($customer);
    }

    public function anzeigen(Customer $customer): WarenkorbAnsicht
    {
        return $this->baueAnsicht(
            customer: $customer,
            warenkorb: $this->warenkorbRepository->findFuerCustomer($customer),
        );
    }

    /** Lesend: legt keinen Warenkorb an; null, wenn keiner existiert. */
    public function eigener(Customer $customer): ?EigenerWarenkorb
    {
        $warenkorb = $this->warenkorbRepository->findFuerCustomer($customer);

        return $warenkorb === null ? null : $this->eigenerAus(customer: $customer, warenkorb: $warenkorb);
    }

    /** null bei fremder oder unbekannter ID. */
    public function eigenerMitId(Customer $customer, Uuid $warenkorbId): ?EigenerWarenkorb
    {
        $warenkorb = $this->warenkorbRepository->findFuerCustomer($customer);
        if ($warenkorb === null || !$warenkorb->getId()->equals($warenkorbId)) {
            return null;
        }

        return $this->eigenerAus(customer: $customer, warenkorb: $warenkorb);
    }

    /** @return bool true, wenn der Warenkorb neu angelegt wurde */
    public function anlegen(Customer $customer): bool
    {
        return $this->warenkorbRepository->legeAnFallsFehlt($customer);
    }

    public function gehoertCustomer(Customer $customer, Uuid $warenkorbId): bool
    {
        return $this->warenkorbRepository->gehoertCustomer(warenkorbId: $warenkorbId, customer: $customer);
    }

    private function eigenerAus(Customer $customer, Warenkorb $warenkorb): EigenerWarenkorb
    {
        return new EigenerWarenkorb(
            id: $warenkorb->getId(),
            ansicht: $this->baueAnsicht(customer: $customer, warenkorb: $warenkorb),
        );
    }

    private function baueAnsicht(Customer $customer, ?Warenkorb $warenkorb): WarenkorbAnsicht
    {
        $eintraege = [];
        foreach ($warenkorb?->getPositionen() ?? [] as $position) {
            $eintraege[] = [
                'positionId' => $position->getId(),
                'wareId' => $position->getWare()->getId(),
                'snapshot' => $position->getPreisSnapshot(),
                'am' => $position->getHinzugefuegtAm(),
                'ware' => $position->getWare(),
            ];
        }

        return $this->ansichtBauer->baue(
            eintraege: $eintraege,
            jetzt: \DateTimeImmutable::createFromInterface($this->clock->now()),
            eigeneBestellungId: $this->bestellungRepository->findLaufendeIdFuerCustomer($customer),
        );
    }
}
