<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use App\Warenkorb\Hinzufuegeergebnis;
use Symfony\Component\Uid\Uuid;

/**
 * Der Warenkorb, auf dem die Weboberfläche arbeitet (Gast: Session, Customer: Datenbank).
 */
interface WarenkorbQuelle
{
    public function anzahl(): int;

    public function anzeigen(): WarenkorbAnsicht;

    /** @return list<string> Ware-IDs (RFC 4122) in Reihenfolge des Hinzufügens */
    public function wareIds(): array;

    /**
     * @throws \App\Warenkorb\Exception\WareNichtGefunden
     * @throws \App\Ware\WareVerkauft
     * @throws \App\Warenkorb\Exception\WarenkorbVoll
     */
    public function hinzufuegen(Uuid $wareId): Hinzufuegeergebnis;

    /** @return bool false, wenn die Ware nicht im Warenkorb liegt */
    public function entfernen(Uuid $wareId): bool;

    public function leeren(): void;
}
