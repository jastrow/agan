<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Entity\Customer;
use App\Repository\WareRepository;
use App\Repository\WarenkorbRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Übernimmt Positionen eines Session-Warenkorbs (Snapshot und Zeitpunkt bleiben erhalten) in den Customer-Warenkorb.
 * Kennt weder HTTP noch Session.
 */
#[AsAlias(UebernahmeInterface::class)]
final readonly class Uebernahme implements UebernahmeInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WarenkorbRepository $warenkorbRepository,
        private WareRepository $wareRepository,
        private HinzufuegenRegel $regel,
    ) {
    }

    public function uebernehmen(Customer $customer, array $positionen): Uebernahmeergebnis
    {
        $eindeutig = [];
        foreach ($positionen as $position) {
            $eindeutig[$position->wareId->toRfc4122()] ??= $position;
        }
        if ($eindeutig === []) {
            return new Uebernahmeergebnis(uebernommen: [], abgelehnt: []);
        }

        return $this->entityManager->wrapInTransaction(function () use ($customer, $eindeutig): Uebernahmeergebnis {
            $warenkorb = $this->warenkorbRepository->findOderLegeAnGesperrt($customer);
            $waren = $this->wareRepository->findNachIds(array_map(
                callback: static fn (UebernahmePosition $p) => $p->wareId,
                array: array_values($eindeutig),
            ));

            $uebernommen = [];
            $abgelehnt = [];
            foreach ($eindeutig as $schluessel => $position) {
                $ware = $waren[$schluessel] ?? null;
                $entscheidung = $this->regel->bewerte(
                    ware: $ware,
                    bereitsEnthalten: $warenkorb->enthaelt($position->wareId),
                    anzahl: $warenkorb->anzahlPositionen(),
                );

                $grund = $entscheidung->alsAblehnungsgrund();
                if ($grund !== null) {
                    $abgelehnt[] = new Ablehnung(wareId: $position->wareId, grund: $grund);
                    continue;
                }

                if ($entscheidung === Entscheidung::Hinzufuegen) {
                    \assert($ware !== null);
                    $warenkorb->hinzufuegen(
                        ware: $ware,
                        preisSnapshot: $position->preisSnapshot,
                        am: $position->hinzugefuegtAm,
                    );
                }
                $uebernommen[] = $position->wareId;
            }

            $this->entityManager->flush();

            return new Uebernahmeergebnis(uebernommen: $uebernommen, abgelehnt: $abgelehnt);
        });
    }
}
