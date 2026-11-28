<?php

declare(strict_types=1);

namespace App\Bestellung;

/** „Abgelaufen“ ist kein Status, sondern aus `laeuftAbAm` abgeleitet. */
enum Bestellstatus: string
{
    case InBestellung = 'in_bestellung';
    case Bestellt = 'bestellt';
    case Abgebrochen = 'abgebrochen';
}
