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
     */
    public function baue(array $eintraege): WarenkorbAnsicht
    {
        $positionen = [];
        $summe = 0;

        foreach ($eintraege as $eintrag) {
            $ware = $eintrag['ware'];
            $verfuegbar = $ware !== null && !$ware->isGeloescht() && !$ware->isVerkauft();
            $aktuellerPreis = $ware?->getPreis();

            if ($verfuegbar) {
                $summe += $eintrag['snapshot'];
            }

            $positionen[] = new PositionsAnsicht(
                $eintrag['positionId'],
                $eintrag['wareId'],
                $eintrag['snapshot'],
                $aktuellerPreis,
                $aktuellerPreis !== null && $aktuellerPreis !== $eintrag['snapshot'],
                $verfuegbar,
                $eintrag['am'],
                $ware,
            );
        }

        return new WarenkorbAnsicht($positionen, $summe, \count($positionen));
    }
}
