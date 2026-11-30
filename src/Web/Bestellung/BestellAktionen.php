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
use App\Bestellung\GastBestellungSitzung;
use App\Bestellung\SessionBestellung;
use App\Bestellung\Sperrgrund;
use App\Repository\WareRepository;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Web\Warenkorb\WarenkorbMeldung;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Aktionen der Weboberfläche auf der Gast-Bestellung; fachliche Fehler werden zu Meldungen.
 */
final readonly class BestellAktionen
{
    public function __construct(
        private BestellDrosselung $drosselung,
        private LaufendeGastBestellung $laufende,
        private GastBestellungSitzung $bestellId,
        private SessionBestellung $bestellung,
        private WareRepository $wareRepository,
    ) {
    }

    public function starten(Request $request): BestellErgebnis
    {
        try {
            $this->drosselung->start(
                BestellDrosselung::schluesselFuerIp($request->getClientIp() ?? 'unbekannt'),
            );
        } catch (TooManyRequestsHttpException $e) {
            return new BestellErgebnis(
                route: 'web_warenkorb',
                retryAfter: (int) ($e->getHeaders()['Retry-After'] ?? 0),
            );
        }

        if ($this->laufende->laeuft()) {
            return new BestellErgebnis(route: 'web_bestellung');
        }

        try {
            $this->bestellung->starten();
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
        $id = $this->bestellId->id();
        if ($id === null) {
            return $this->keineBestellung();
        }

        try {
            $this->bestellung->abbrechen($id);
        } catch (BestellungNichtGefunden) {
            $this->bestellId->vergessen();

            return $this->keineBestellung();
        } catch (BestellungBereitsAbgeschlossen) {
            $this->bestellId->vergessen();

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
        try {
            $this->drosselung->abschluss(
                BestellDrosselung::schluesselFuerIp($request->getClientIp() ?? 'unbekannt'),
            );
        } catch (TooManyRequestsHttpException $e) {
            return new BestellErgebnis(
                route: 'web_warenkorb',
                retryAfter: (int) ($e->getHeaders()['Retry-After'] ?? 0),
            );
        }

        $id = $this->bestellId->id();
        if ($id === null) {
            return $this->keineBestellung();
        }

        try {
            $bestellung = $this->bestellung->abschliessen($id);
        } catch (BestellungAbgelaufen) {
            return $this->fehler(typ: 'warning', text: 'Die Bestellung ist abgelaufen. Bitte neu bestellen.');
        } catch (BestellungAbgebrochen) {
            return $this->vergessenMitMeldung(typ: 'warning', text: 'Die Bestellung wurde abgebrochen.');
        } catch (BestellungBereitsAbgeschlossen) {
            return $this->vergessenMitMeldung(typ: 'info', text: 'Die Bestellung ist bereits abgeschlossen.');
        } catch (BestellungNichtGefunden) {
            return $this->vergessenMitMeldung(typ: 'info', text: 'Es läuft keine Bestellung.');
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

    private function vergessenMitMeldung(string $typ, string $text): BestellErgebnis
    {
        $this->bestellId->vergessen();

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
