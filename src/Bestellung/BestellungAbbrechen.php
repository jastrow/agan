<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Entity\Customer;
use App\Repository\BestellungRepository;
use App\Repository\WarenkorbRepository;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Bricht eine laufende Bestellung ab und gibt deren Sperren frei (auch nach Ablauf der 60 Minuten).
 */
final readonly class BestellungAbbrechen
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BestellungRepository $bestellungRepository,
        private WarenkorbRepository $warenkorbRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Idempotent: eine bereits abgebrochene Bestellung bleibt abgebrochen.
     *
     * @throws BestellungNichtGefunden
     * @throws BestellungBereitsAbgeschlossen
     * @throws BestellungKonflikt
     */
    public function abbrechen(Kaeufer $kaeufer, Uuid $id): void
    {
        // Ablehnung erst nach der Transaktion werfen: eine Exception im Closure schließt den EntityManager.
        try {
            $ablehnung = $this->entityManager->wrapInTransaction(
                fn (): ?\DomainException => $this->abbrechenInTransaktion(kaeufer: $kaeufer, id: $id),
            );
        } catch (OptimisticLockException | DeadlockException $konflikt) {
            throw new BestellungKonflikt($konflikt);
        }

        if ($ablehnung !== null) {
            throw $ablehnung;
        }
    }

    /**
     * Für die Konto-Löschung: läuft in der Transaktion des Aufrufers und sperrt den Warenkorb nicht selbst.
     */
    public function laufendeFuerCustomerAbbrechen(Customer $customer): void
    {
        $this->bestellungRepository->findLaufendeFuerCustomer($customer)?->abbrechen($this->jetzt());
    }

    private function abbrechenInTransaktion(Kaeufer $kaeufer, Uuid $id): ?\DomainException
    {
        $customer = $kaeufer->getCustomer();
        if ($customer !== null) {
            // Mutex je Customer: serialisiert Abschluss, Abbruch und Neustart desselben Käufers.
            $this->warenkorbRepository->findOderLegeAnGesperrt($customer);
        }

        $bestellung = $this->bestellungRepository->findMitPositionenUndWaren($id);
        if ($bestellung === null || !$kaeufer->darfZugreifen($bestellung)) {
            return new BestellungNichtGefunden();
        }

        switch ($bestellung->getStatus()) {
            case Bestellstatus::Bestellt:
                return new BestellungBereitsAbgeschlossen();
            case Bestellstatus::Abgebrochen:
                return null;
            case Bestellstatus::InBestellung:
                $bestellung->abbrechen($this->jetzt());
                $this->entityManager->flush();

                return null;
        }
    }

    private function jetzt(): \DateTimeImmutable
    {
        $jetzt = \DateTimeImmutable::createFromInterface($this->clock->now());

        return $jetzt->setTimestamp($jetzt->getTimestamp());
    }
}
