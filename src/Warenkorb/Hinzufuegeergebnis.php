<?php

declare(strict_types=1);

namespace App\Warenkorb;

enum Hinzufuegeergebnis
{
    case Neu;
    case BereitsVorhanden;
}
