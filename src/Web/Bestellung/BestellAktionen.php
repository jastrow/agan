<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Bestellung\BestellDrosselung;
use App\Bestellung\Exception\BestellungAbgebrochen;
use App\Bestellung\Exception\BestellungAbgelaufen;
use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Bestellung\Exception\WarenNichtBestellbar;
use App\Bestellung\Sperrgrund;
use App\Repository\WareRepository;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Web\Warenkorb\WarenkorbMeldung;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Aktionen der Weboberfläche auf der Bestellung des aktuellen Käufers (Gast oder Customer);
 * fachliche Fehler werden zu Meldungen.
 */
final readonly class BestellAktionen
{
    public function __construct(
        private BestellDrosselung $drosselung,
        private BestellQuelleWahl $quelleWahl,
        private WareRepository $wareRepository,
    ) {
    }

    public function starten(Request $request): BestellErgebnis
    {
        $quelle = $this->quelleWahl->aktuelle();
        try {
            $this->drosselung->start($quelle->drosselSchluessel($request));
        } catch (TooManyRequestsHttpException $e) {
            return new BestellErgebnis(
                route: 'web_warenkorb',
                retryAfter: (int) ($e->getHeaders()['Retry-After'] ?? 0),
            );
        }

        if ($quelle->laeuft()) {
            return new BestellErgebnis(route: 'web_bestellung');
        }

        try {
            $quelle->starten();
        } catch (WarenkorbLeer) {
            return $this->fehler(typ: 'warning', text: 'Der Warenkorb ist leer.');
        } catch (WarenNichtBestellbar $nichtBestellbar) {
            return $this->fehler(typ: 'danger', text: $this->nichtBestellbarText($nichtBestellbar));
        } catch (BestellungKonflikt) {
            return $this->fehler(typ: 'warning', text: 'Parallel bestellt, bitte erneut versuchen.');
        } catch (WarenkorbVoll) {
            return $this->fehler(typ: 'warning', text: WarenkorbMeldung::Voll->text());
        }

        return new BestellErgebnis(route: 'web_bestellung');
    }

    public function abbrechen(): BestellErgebnis
    {
        $quelle = $this->quelleWahl->aktuelle();
        $id = $quelle->laufendeId();
        if ($id === null) {
            return $this->keineBestellung();
        }

        try {
            $quelle->abbrechen($id);
        } catch (BestellungNichtGefunden) {
            $quelle->vergessen();

            return $this->keineBestellung();
        } catch (BestellungBereitsAbgeschlossen) {
            $quelle->vergessen();

            return new BestellErgebnis(
                route: 'web_warenkorb',
                meldungen: [['typ' => 'info', 'text' => 'Die Bestellung ist bereits abgeschlossen.']],
            );
        } catch (BestellungKonflikt) {
            return new BestellErgebnis(
                route: 'web_bestellung',
                meldungen: [['typ' => 'warning', 'text' => 'Parallel bestellt, bitte erneut versuchen.']],
            );
        }

        return new BestellErgebnis(
            route: 'web_warenkorb',
            meldungen: [['typ' => 'success', 'text' => 'Die Bestellung wurde abgebrochen.']],
        );
    }

    public function abschliessen(Request $request): BestellErgebnis
    {
        $quelle = $this->quelleWahl->aktuelle();
        try {
            $this->drosselung->abschluss($quelle->drosselSchluessel($request));
        } catch (TooManyRequestsHttpException $e) {
            return new BestellErgebnis(
                route: 'web_warenkorb',
                retryAfter: (int) ($e->getHeaders()['Retry-After'] ?? 0),
            );
        }

        $id = $quelle->laufendeId();
        if ($id === null) {
            return $this->keineBestellung();
        }

        try {
            $bestellung = $quelle->abschliessen($id);
        } catch (BestellungAbgelaufen) {
            return $this->fehler(typ: 'warning', text: 'Die Bestellung ist abgelaufen. Bitte neu bestellen.');
        } catch (BestellungAbgebrochen) {
            return $this->vergessenMitMeldung(
                quelle: $quelle,
                typ: 'warning',
                text: 'Die Bestellung wurde abgebrochen.',
            );
        } catch (BestellungBereitsAbgeschlossen) {
            return $this->vergessenMitMeldung(
                quelle: $quelle,
                typ: 'info',
                text: 'Die Bestellung ist bereits abgeschlossen.',
            );
        } catch (BestellungNichtGefunden) {
            return $this->vergessenMitMeldung(quelle: $quelle, typ: 'info', text: 'Es läuft keine Bestellung.');
        } catch (WarenNichtBestellbar $nichtBestellbar) {
            return $this->fehler(typ: 'danger', text: $this->nichtBestellbarText($nichtBestellbar));
        } catch (BestellungKonflikt) {
            return new BestellErgebnis(
                route: 'web_bestellung',
                meldungen: [['typ' => 'warning', 'text' => 'Parallel bestellt, bitte erneut versuchen.']],
            );
        }

        return new BestellErgebnis(
            route: 'web_bestellung_bestaetigung',
            bestaetigung: Bestaetigung::ausBestellung($bestellung),
        );
    }

    private function vergessenMitMeldung(BestellQuelle $quelle, string $typ, string $text): BestellErgebnis
    {
        $quelle->vergessen();

        return $this->fehler(typ: $typ, text: $text);
    }

    private function keineBestellung(): BestellErgebnis
    {
        return new BestellErgebnis(
            route: 'web_warenkorb',
            meldungen: [['typ' => 'info', 'text' => 'Es läuft keine Bestellung.']],
        );
    }

    private function fehler(string $typ, string $text): BestellErgebnis
    {
        return new BestellErgebnis(route: 'web_warenkorb', meldungen: [['typ' => $typ, 'text' => $text]]);
    }

    private function nichtBestellbarText(WarenNichtBestellbar $nichtBestellbar): string
    {
        $waren = $nichtBestellbar->getWaren();
        $gefunden = $this->wareRepository->findNachIds(array_map(
            callback: static fn (array $eintrag) => $eintrag['wareId'],
            array: $waren,
        ));

        $teile = [];
        foreach ($waren as $eintrag) {
            $ware = $gefunden[$eintrag['wareId']->toRfc4122()] ?? null;
            $bezeichnung = $ware === null
                ? 'Unbekannte Ware'
                : $ware->getHersteller()->getName() . ' ' . $ware->getModell()->getName() . ' '
                    . $ware->getVersion()->getName();
            $teile[] = $bezeichnung . ' (' . $this->grundText($eintrag['grund']) . ')';
        }

        return 'Nicht bestellbar: ' . implode(separator: ', ', array: $teile);
    }

    private function grundText(Sperrgrund $grund): string
    {
        return match ($grund) {
            Sperrgrund::Unbekannt => 'unbekannt',
            Sperrgrund::Geloescht => 'nicht mehr verfügbar',
            Sperrgrund::Verkauft => 'verkauft',
            Sperrgrund::Gesperrt => 'reserviert',
        };
    }
}
