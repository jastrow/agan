<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Bestellung\Exception\BestellungAbgebrochen;
use App\Bestellung\Exception\BestellungAbgelaufen;
use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Entity\Bestellung;
use App\Warenkorb\Exception\WarenkorbVoll;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * Bestellung des aktuellen Käufers in der Weboberfläche: Gast (Session) oder angemeldeter Customer (Datenbank).
 */
interface BestellQuelle
{
    public function lage(): BestellLage;

    public function laeuft(): bool;

    /** Id der eigenen Bestellung, sofern es eine gibt; nie aus der Anfrage. */
    public function laufendeId(): ?Uuid;

    /**
     * @throws WarenkorbLeer
     * @throws WarenkorbVoll
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function starten(): Bestellung;

    /**
     * @throws BestellungNichtGefunden
     * @throws BestellungAbgelaufen
     * @throws BestellungAbgebrochen
     * @throws BestellungBereitsAbgeschlossen
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function abschliessen(Uuid $id): Bestellung;

    /**
     * @throws BestellungNichtGefunden
     * @throws BestellungBereitsAbgeschlossen
     * @throws BestellungKonflikt
     */
    public function abbrechen(Uuid $id): void;

    /** Vergisst eine gemerkte Bestell-Id (nur Gast; beim Customer ohne Wirkung). */
    public function vergessen(): void;

    public function drosselSchluessel(Request $request): string;
}
