<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Entity\Bestellung;
use App\Entity\Customer;
use App\Repository\BestellungRepository;
use App\Repository\WareRepository;
use App\Repository\WarenkorbRepository;
use App\Warenkorb\Exception\WarenkorbVoll;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Startet eine Bestellung: sperrt alle Waren 60 Minuten für die neue Bestellung, alles oder nichts.
 */
final readonly class BestellungStarten
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WarenkorbRepository $warenkorbRepository,
        private WareRepository $wareRepository,
        private BestellungRepository $bestellungRepository,
        private SperrRegel $sperrRegel,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Gastpfad: die Eingaben liegen schon vor (Session-Warenkorb).
     *
     * @param list<Bestelleingabe> $eingaben
     *
     * @throws WarenkorbLeer
     * @throws WarenkorbVoll
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function starten(Kaeufer $kaeufer, array $eingaben): Bestellung
    {
        return $this->ausfuehren(kaeufer: $kaeufer, eingaben: $eingaben);
    }

    /**
     * Customer-Pfad: die Positionen kommen aus dem Warenkorb in der Datenbank und werden erst gelesen,
     * nachdem dieser gesperrt ist.
     *
     * @throws WarenkorbLeer
     * @throws WarenkorbVoll
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function startenAusWarenkorb(Customer $customer): Bestellung
    {
        return $this->ausfuehren(kaeufer: Kaeufer::customer($customer), eingaben: null);
    }

    /**
     * @param list<Bestelleingabe>|null $eingaben null: aus dem gesperrten Warenkorb des Customers lesen
     */
    private function ausfuehren(Kaeufer $kaeufer, ?array $eingaben): Bestellung
    {
        // Ablehnung erst nach der Transaktion werfen: eine Exception im Closure schließt den EntityManager.
        try {
            $ergebnis = $this->entityManager->wrapInTransaction(
                fn (): Bestellung|WarenNichtBestellbar|WarenkorbLeer|WarenkorbVoll
                    => $this->startenInTransaktion(kaeufer: $kaeufer, eingaben: $eingaben),
            );
        } catch (OptimisticLockException | DeadlockException $konflikt) {
            throw new BestellungKonflikt($konflikt);
        }

        if ($ergebnis instanceof Bestellung) {
            return $ergebnis;
        }

        throw $ergebnis;
    }

    /**
     * @param list<Bestelleingabe>|null $eingaben
     */
    private function startenInTransaktion(
        Kaeufer $kaeufer,
        ?array $eingaben,
    ): Bestellung|WarenNichtBestellbar|WarenkorbLeer|WarenkorbVoll {
        $customer = $kaeufer->getCustomer();
        if ($customer !== null) {
            // Mutex je Customer: serialisiert parallele Starts desselben Käufers.
            $warenkorb = $this->warenkorbRepository->findOderLegeAnGesperrt($customer);
            if ($eingaben === null) {
                $eingaben = array_map(
                    callback: static fn (array $zeile): Bestelleingabe => new Bestelleingabe(
                        wareId: $zeile['wareId'],
                        warenkorbPreis: $zeile['preisSnapshot'],
                    ),
                    array: $this->warenkorbRepository->findPositionenAktuell($warenkorb),
                );
            }
        }
        \assert($eingaben !== null);

        $nachId = [];
        foreach ($eingaben as $eingabe) {
            $nachId[$eingabe->wareId->toRfc4122()] ??= $eingabe;
        }
        if ($nachId === []) {
            return new WarenkorbLeer();
        }
        if (\count($nachId) > Bestellung::MAX_POSITIONEN) {
            return new WarenkorbVoll();
        }
        ksort($nachId);

        $jetzt = $this->jetzt();
        $alte = $this->findeAlte($kaeufer);
        $waren = $this->wareRepository->findNachIds(array_map(
            callback: static fn (Bestelleingabe $eingabe): Uuid => $eingabe->wareId,
            array: array_values($nachId),
        ));

        $konflikte = [];
        foreach ($nachId as $id => $eingabe) {
            $grund = $this->sperrRegel->bewerte(ware: $waren[$id] ?? null, jetzt: $jetzt, eigeneAlte: $alte);
            if ($grund !== null) {
                $konflikte[] = ['wareId' => $eingabe->wareId, 'grund' => $grund];
            }
        }
        if ($konflikte !== []) {
            return new WarenNichtBestellbar($konflikte);
        }

        $alte?->abbrechen($jetzt);

        $bestellung = new Bestellung(customer: $customer, jetzt: $jetzt);
        foreach ($nachId as $id => $eingabe) {
            $ware = $waren[$id];
            $bestellung->positionHinzufuegen(
                ware: $ware,
                preis: $ware->getPreis(),
                warenkorbPreis: $eingabe->warenkorbPreis,
            );
            $ware->sperren(bestellung: $bestellung, bis: $bestellung->getLaeuftAbAm());
        }
        $this->entityManager->persist($bestellung);
        $this->entityManager->flush();

        return $bestellung;
    }

    private function findeAlte(Kaeufer $kaeufer): ?Bestellung
    {
        $customer = $kaeufer->getCustomer();
        if ($customer !== null) {
            return $this->bestellungRepository->findLaufendeFuerCustomer($customer);
        }

        $id = $kaeufer->getBestellIdAusSession();
        $bestellung = $id === null ? null : $this->bestellungRepository->find($id);

        return $bestellung !== null && $kaeufer->darfZugreifen($bestellung)
            && $bestellung->getStatus() === Bestellstatus::InBestellung
            ? $bestellung
            : null;
    }

    private function jetzt(): \DateTimeImmutable
    {
        $jetzt = \DateTimeImmutable::createFromInterface($this->clock->now());

        return $jetzt->setTimestamp($jetzt->getTimestamp());
    }
}
