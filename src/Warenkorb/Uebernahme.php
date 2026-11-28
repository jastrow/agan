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
            return new Uebernahmeergebnis([], []);
        }

        return $this->entityManager->wrapInTransaction(function () use ($customer, $eindeutig): Uebernahmeergebnis {
            $warenkorb = $this->warenkorbRepository->findOderLegeAnGesperrt($customer);
            $waren = $this->wareRepository->findNachIds(array_map(
                static fn (UebernahmePosition $p) => $p->wareId,
                array_values($eindeutig),
            ));

            $uebernommen = [];
            $abgelehnt = [];
            foreach ($eindeutig as $schluessel => $position) {
                $ware = $waren[$schluessel] ?? null;
                $entscheidung = $this->regel->bewerte(
                    $ware,
                    $warenkorb->enthaelt($position->wareId),
                    $warenkorb->anzahlPositionen(),
                );

                $grund = $entscheidung->alsAblehnungsgrund();
                if ($grund !== null) {
                    $abgelehnt[] = new Ablehnung($position->wareId, $grund);
                    continue;
                }

                if ($entscheidung === Entscheidung::Hinzufuegen) {
                    \assert($ware !== null);
                    $warenkorb->hinzufuegen($ware, $position->preisSnapshot, $position->hinzugefuegtAm);
                }
                $uebernommen[] = $position->wareId;
            }

            $this->entityManager->flush();

            return new Uebernahmeergebnis($uebernommen, $abgelehnt);
        });
    }
}
