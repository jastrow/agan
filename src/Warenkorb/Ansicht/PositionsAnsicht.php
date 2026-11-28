<?php

declare(strict_types=1);

namespace App\Warenkorb\Ansicht;

use App\Entity\Ware;
use Symfony\Component\Uid\Uuid;

/**
 * Eine Position, transportunabhängig (Datenbank-Warenkorb oder später Session). `positionId` ist ohne Datenbank null.
 */
final readonly class PositionsAnsicht
{
    /**
     * @param ?Ware $ware Kurzinfo (Hersteller, Modell, Version, Farbe, Zustand); null, wenn die Ware unbekannt ist
     */
    public function __construct(
        public ?Uuid $positionId,
        public Uuid $wareId,
        public int $preisSnapshot,
        public ?int $aktuellerPreis,
        public bool $preisAbweichung,
        public bool $verfuegbar,
        public bool $gesperrt,
        public bool $inEigenerBestellung,
        public \DateTimeImmutable $hinzugefuegtAm,
        public ?Ware $ware,
    ) {
    }
}
