<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Entity\Customer;
use App\Repository\BestellungRepository;
use App\Repository\WareRepository;
use App\Repository\WarenkorbRepository;
use App\Warenkorb\Ansicht\AnsichtBauer;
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

    public function leeren(Customer $customer): void
    {
        $this->warenkorbRepository->leereFuerCustomer($customer);
    }

    public function anzeigen(Customer $customer): WarenkorbAnsicht
    {
        $warenkorb = $this->warenkorbRepository->findFuerCustomer($customer);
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
