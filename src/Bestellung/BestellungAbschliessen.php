<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Bestellung\Exception\BestellungAbgebrochen;
use App\Bestellung\Exception\BestellungAbgelaufen;
use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Entity\Bestellung;
use App\Repository\BestellungRepository;
use App\Repository\WarenkorbRepository;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Schließt eine laufende Bestellung ab: alle Waren werden verkauft, alles oder nichts.
 */
final readonly class BestellungAbschliessen
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BestellungRepository $bestellungRepository,
        private WarenkorbRepository $warenkorbRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws BestellungNichtGefunden
     * @throws BestellungAbgelaufen
     * @throws BestellungAbgebrochen
     * @throws BestellungBereitsAbgeschlossen
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function abschliessen(Kaeufer $kaeufer, Uuid $id): Bestellung
    {
        // Ablehnung erst nach der Transaktion werfen: eine Exception im Closure schließt den EntityManager.
        try {
            $ergebnis = $this->entityManager->wrapInTransaction(
                fn (): Bestellung|\DomainException => $this->abschliessenInTransaktion(kaeufer: $kaeufer, id: $id),
            );
        } catch (OptimisticLockException | DeadlockException $konflikt) {
            throw new BestellungKonflikt($konflikt);
        }

        if ($ergebnis instanceof \DomainException) {
            throw $ergebnis;
        }

        return $ergebnis;
    }

    private function abschliessenInTransaktion(Kaeufer $kaeufer, Uuid $id): Bestellung|\DomainException
    {
        $customer = $kaeufer->getCustomer();
        // Mutex je Customer: serialisiert Abschluss, Abbruch und Neustart desselben Käufers.
        $warenkorb = $customer === null ? null : $this->warenkorbRepository->findOderLegeAnGesperrt($customer);

        $bestellung = $this->bestellungRepository->findMitPositionenUndWaren($id);
        if ($bestellung === null || !$kaeufer->darfZugreifen($bestellung)) {
            return new BestellungNichtGefunden();
        }

        $jetzt = \DateTimeImmutable::createFromInterface($this->clock->now());
        $jetzt = $jetzt->setTimestamp($jetzt->getTimestamp());

        $ablehnung = match ($bestellung->getStatus()) {
            Bestellstatus::Abgebrochen => new BestellungAbgebrochen(),
            Bestellstatus::Bestellt => new BestellungBereitsAbgeschlossen(),
            Bestellstatus::InBestellung => $bestellung->isAbgelaufen($jetzt) ? new BestellungAbgelaufen() : null,
        };
        if ($ablehnung !== null) {
            return $ablehnung;
        }

        $konflikte = [];
        foreach ($bestellung->getPositionen() as $position) {
            $ware = $position->getWare();
            $grund = match (true) {
                $ware->isGeloescht() => Sperrgrund::Geloescht,
                $ware->isVerkauft() => Sperrgrund::Verkauft,
                $ware->aktiveSperreVon($jetzt)?->getId()->equals($bestellung->getId()) !== true => Sperrgrund::Gesperrt,
                default => null,
            };
            if ($grund !== null) {
                $konflikte[] = ['wareId' => $ware->getId(), 'grund' => $grund];
            }
        }
        if ($konflikte !== []) {
            return new WarenNichtBestellbar($konflikte);
        }

        $bestellung->abschliessen($jetzt);
        $wareIds = [];
        foreach ($bestellung->getPositionen() as $position) {
            $position->getWare()->verkaufen(bestellung: $bestellung, am: $jetzt);
            $wareIds[] = $position->getWare()->getId();
        }
        $warenkorb?->entferneWaren($wareIds);
        $this->entityManager->flush();

        return $bestellung;
    }
}
