<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

enum BestellZustand
{
    case Keine;
    case Laeuft;
    case Abgelaufen;
    case Abgebrochen;
    case Abgeschlossen;
}
