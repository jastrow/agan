<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Bestellung\Exception\BestellungAbgebrochen;
use App\Bestellung\Exception\BestellungAbgelaufen;
use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Entity\Bestellung;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Warenkorb\SessionWarenkorb;
use Symfony\Component\Uid\Uuid;

/**
 * Bestellung eines Gastes ohne Konto: Positionen aus dem Session-Warenkorb, Bestell-ID in der Session.
 */
final readonly class SessionBestellung
{
    public function __construct(
        private GastBestellungSitzung $sitzung,
        private SessionWarenkorb $warenkorb,
        private BestellungStarten $kernStarten,
        private BestellungAbschliessen $kernAbschliessen,
        private BestellungAbbrechen $kernAbbrechen,
    ) {
    }

    /**
     * Eine noch laufende Gast-Bestellung dieser Session wird dabei abgebrochen.
     *
     * @throws WarenkorbLeer
     * @throws WarenkorbVoll
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function starten(): Bestellung
    {
        $eingaben = array_map(
            callback: static fn ($position): Bestelleingabe => new Bestelleingabe(
                wareId: $position->wareId,
                warenkorbPreis: $position->preisSnapshot,
            ),
            array: $this->warenkorb->positionen(),
        );

        $bestellung = $this->kernStarten->starten(kaeufer: Kaeufer::gast($this->sitzung->id()), eingaben: $eingaben);
        $this->sitzung->merken($bestellung->getId());

        return $bestellung;
    }

    /**
     * @throws BestellungNichtGefunden
     * @throws BestellungAbgelaufen
     * @throws BestellungAbgebrochen
     * @throws BestellungBereitsAbgeschlossen
     * @throws WarenNichtBestellbar
     * @throws BestellungKonflikt
     */
    public function abschliessen(Uuid $id): Bestellung
    {
        $bestellung = $this->kernAbschliessen->abschliessen(kaeufer: Kaeufer::gast($this->sitzung->id()), id: $id);
        $this->warenkorb->entferneWaren(array_values(array_map(
            callback: static fn ($position): Uuid => $position->getWare()->getId(),
            array: $bestellung->getPositionen()->toArray(),
        )));
        $this->sitzung->vergessen();

        return $bestellung;
    }

    /**
     * @throws BestellungNichtGefunden
     * @throws BestellungBereitsAbgeschlossen
     * @throws BestellungKonflikt
     */
    public function abbrechen(Uuid $id): void
    {
        $this->kernAbbrechen->abbrechen(kaeufer: Kaeufer::gast($this->sitzung->id()), id: $id);
        $this->sitzung->vergessen();
    }
}
