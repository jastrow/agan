<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Entity\Ware;
use App\Entity\Warenkorb;

/**
 * Fachliche Entscheidung, ob eine Ware in den Warenkorb gelegt wird.
 * Eine gesperrte Ware (`lockedUntil` in der Zukunft) ist erlaubt.
 */
final readonly class HinzufuegenRegel
{
    public function bewerte(?Ware $ware, bool $bereitsEnthalten, int $anzahl): Entscheidung
    {
        return match (true) {
            $bereitsEnthalten => Entscheidung::BereitsVorhanden,
            $ware === null || $ware->isGeloescht() => Entscheidung::NichtGefunden,
            $ware->isVerkauft() => Entscheidung::Verkauft,
            $anzahl >= Warenkorb::MAX_POSITIONEN => Entscheidung::Limit,
            default => Entscheidung::Hinzufuegen,
        };
    }
}
