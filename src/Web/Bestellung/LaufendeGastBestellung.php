<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Bestellung\GastBestellungSitzung;
use App\Bestellung\Kaeufer;
use App\Repository\BestellungRepository;
use App\Web\BestehendeSitzung;
use Symfony\Component\Clock\ClockInterface;

/**
 * Ermittelt, in welchem Zustand die Bestellung der aktuellen Gast-Session ist (startet keine Session).
 */
final readonly class LaufendeGastBestellung
{
    public function __construct(
        private BestehendeSitzung $sitzung,
        private GastBestellungSitzung $bestellId,
        private BestellungRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    public function lage(): BestellLage
    {
        if (!$this->sitzung->vorhanden()) {
            return new BestellLage(BestellZustand::Keine);
        }

        $id = $this->bestellId->id();
        if ($id === null) {
            return new BestellLage(BestellZustand::Keine);
        }

        $bestellung = $this->repository->findMitPositionenUndWaren($id);
        if ($bestellung === null || !Kaeufer::gast($id)->darfZugreifen($bestellung)) {
            return new BestellLage(BestellZustand::Keine);
        }

        return BestellLage::ausBestellung($bestellung, \DateTimeImmutable::createFromInterface($this->clock->now()));
    }

    public function laeuft(): bool
    {
        return $this->lage()->zustand === BestellZustand::Laeuft;
    }
}
