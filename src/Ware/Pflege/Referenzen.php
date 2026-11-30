<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Ware\Feldfehler;
use App\Repository\AktivFindbar;
use App\Ware\GeloeschtesStammdatum;
use Symfony\Component\Uid\Uuid;

/**
 * Löst Referenzen aus Requests auf. Unbekannt und gelöscht werden nach außen nicht unterschieden.
 */
final readonly class Referenzen
{
    public const string ZUORDNUNG_FIX = 'Die Zuordnung kann nicht geändert werden.';

    /**
     * @template T of object
     *
     * @param AktivFindbar<T> $repository
     *
     * @return T|null
     */
    public function aufloesen(AktivFindbar $repository, string $id, string $feld, Feldfehler $fehler): ?object
    {
        $referenz = Uuid::isValid($id) ? $repository->findAktiv(Uuid::fromString($id)) : null;
        if ($referenz === null) {
            $fehler->hinzufuegen(feld: $feld, meldung: GeloeschtesStammdatum::MELDUNG);
        }

        return $referenz;
    }

    /**
     * Zuordnungen sind unveränderlich: der übergebene Wert muss der bestehenden Referenz entsprechen.
     */
    public function zuordnungPruefen(string $id, Uuid $erwartet, string $feld, Feldfehler $fehler): void
    {
        if (!Uuid::isValid($id) || !Uuid::fromString($id)->equals($erwartet)) {
            $fehler->hinzufuegen(feld: $feld, meldung: self::ZUORDNUNG_FIX);
        }
    }
}
