<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Entity\Bestellung;
use App\Entity\Ware;

/**
 * Entscheidet, ob eine Ware für einen Bestellstart gesperrt werden kann.
 */
final readonly class SperrRegel
{
    /**
     * @param ?Bestellung $eigeneAlte laufende Bestellung des Käufers, die beim Neustart abgebrochen wird
     *
     * @return ?Sperrgrund null, wenn die Ware sperrbar ist
     */
    public function bewerte(?Ware $ware, \DateTimeImmutable $jetzt, ?Bestellung $eigeneAlte): ?Sperrgrund
    {
        if ($ware === null) {
            return Sperrgrund::Unbekannt;
        }
        if ($ware->isGeloescht()) {
            return Sperrgrund::Geloescht;
        }
        if ($ware->isVerkauft()) {
            return Sperrgrund::Verkauft;
        }

        $sperre = $ware->aktiveSperreVon($jetzt);
        if ($sperre === null || ($eigeneAlte !== null && $sperre->getId()->equals($eigeneAlte->getId()))) {
            return null;
        }

        return Sperrgrund::Gesperrt;
    }
}
