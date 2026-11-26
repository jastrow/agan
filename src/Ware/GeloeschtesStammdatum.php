<?php

declare(strict_types=1);

namespace App\Ware;

use App\Entity\Loeschbar;

/**
 * Neue Datensätze dürfen nicht auf soft-gelöschte Stammdaten verweisen.
 */
final class GeloeschtesStammdatum extends \DomainException
{
    public static function ausschliessen(Loeschbar ...$referenzen): void
    {
        foreach ($referenzen as $referenz) {
            if ($referenz->isGeloescht()) {
                throw new self(\sprintf('%s ist gelöscht und kann nicht referenziert werden.', $referenz::class));
            }
        }
    }
}
