<?php

declare(strict_types=1);

namespace App\Bestellung;

enum Sperrgrund: string
{
    case Unbekannt = 'unbekannt';
    case Geloescht = 'geloescht';
    case Verkauft = 'verkauft';
    case Gesperrt = 'gesperrt';
}
