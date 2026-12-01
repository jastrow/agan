<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Bestellung\Bestellstatus;
use App\Entity\Bestellung;

/** Zustand der Bestellung des aktuellen Käufers; die Bestellung ist außer bei `Keine` gesetzt. */
final readonly class BestellLage
{
    public function __construct(
        public BestellZustand $zustand,
        public ?Bestellung $bestellung = null,
    ) {
    }

    /** Einzige Abbildung von Bestellstatus (und Ablauf) auf den Zustand der Weboberfläche. */
    public static function ausBestellung(Bestellung $bestellung, \DateTimeImmutable $jetzt): self
    {
        // Wie in der Datenbank sekundengenau vergleichen.
        $jetzt = $jetzt->setTimestamp($jetzt->getTimestamp());

        $zustand = match ($bestellung->getStatus()) {
            Bestellstatus::Bestellt => BestellZustand::Abgeschlossen,
            Bestellstatus::Abgebrochen => BestellZustand::Abgebrochen,
            Bestellstatus::InBestellung => $bestellung->isAbgelaufen($jetzt)
                ? BestellZustand::Abgelaufen
                : BestellZustand::Laeuft,
        };

        return new self($zustand, $bestellung);
    }
}
