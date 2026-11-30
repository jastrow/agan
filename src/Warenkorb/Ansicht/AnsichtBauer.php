<?php

declare(strict_types=1);

namespace App\Warenkorb\Ansicht;

use App\Entity\Ware;
use Symfony\Component\Uid\Uuid;

final readonly class AnsichtBauer
{
    /**
     * @param list<array{
     *     positionId: ?Uuid, wareId: Uuid, snapshot: int, am: \DateTimeImmutable, ware: ?Ware
     * }> $eintraege
     * @param ?Uuid $eigeneBestellungId laufende Bestellung des Besuchers; unterscheidet eigene von fremder Sperre
     */
    public function baue(array $eintraege, \DateTimeImmutable $jetzt, ?Uuid $eigeneBestellungId): WarenkorbAnsicht
    {
        $positionen = [];
        $summe = 0;

        foreach ($eintraege as $eintrag) {
            $ware = $eintrag['ware'];
            $verfuegbar = $ware !== null && !$ware->isGeloescht() && !$ware->isVerkauft();
            $aktuellerPreis = $ware?->getPreis();

            $sperrer = $ware?->aktiveSperreVon($jetzt);
            $eigene = $sperrer !== null
                && $eigeneBestellungId !== null
                && $sperrer->getId()->equals($eigeneBestellungId);

            if ($verfuegbar) {
                $summe += $eintrag['snapshot'];
            }

            $positionen[] = new PositionsAnsicht(
                positionId: $eintrag['positionId'],
                wareId: $eintrag['wareId'],
                preisSnapshot: $eintrag['snapshot'],
                aktuellerPreis: $aktuellerPreis,
                preisAbweichung: $aktuellerPreis !== null && $aktuellerPreis !== $eintrag['snapshot'],
                verfuegbar: $verfuegbar,
                gesperrt: $sperrer !== null && !$eigene,
                inEigenerBestellung: $eigene,
                hinzugefuegtAm: $eintrag['am'],
                ware: $ware,
            );
        }

        return new WarenkorbAnsicht(positionen: $positionen, summe: $summe, anzahl: \count($positionen));
    }
}
