<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Bestellung\Exception\BestellungAbgelaufen;
use App\Bestellung\Exception\BestellungAbgebrochen;
use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Entity\Bestellung;
use App\Entity\Customer;
use App\Warenkorb\Exception\WarenkorbVoll;
use Symfony\Component\Uid\Uuid;

/**
 * Bestellen für einen angemeldeten Customer: Die Positionen kommen aus dem Warenkorb in der Datenbank.
 */
final readonly class CustomerBestellung
{
    public function __construct(
        private BestellungStarten $starter,
        private BestellungAbschliessen $abschliesser,
        private BestellungAbbrechen $abbrecher,
    ) {
    }

    /**
     * @throws WarenkorbLeer
     * @throws WarenkorbVoll
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function starten(Customer $customer): Bestellung
    {
        // Die Positionen liest der Start-Service selbst, nachdem er den Warenkorb gesperrt hat.
        return $this->starter->startenAusWarenkorb($customer);
    }

    /**
     * @throws BestellungNichtGefunden
     * @throws BestellungAbgelaufen
     * @throws BestellungAbgebrochen
     * @throws BestellungBereitsAbgeschlossen
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function abschliessen(Customer $customer, Uuid $id): Bestellung
    {
        return $this->abschliesser->abschliessen(kaeufer: Kaeufer::customer($customer), id: $id);
    }

    /**
     * @throws BestellungNichtGefunden
     * @throws BestellungBereitsAbgeschlossen
     * @throws BestellungKonflikt
     */
    public function abbrechen(Customer $customer, Uuid $id): void
    {
        $this->abbrecher->abbrechen(kaeufer: Kaeufer::customer($customer), id: $id);
    }
}
