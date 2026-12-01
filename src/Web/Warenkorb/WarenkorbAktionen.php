<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

use App\Entity\Ware;
use App\Repository\Seite;
use App\Repository\WareRepository;
use App\Ware\WarenSortierung;
use App\Ware\WareVerkauft;
use App\Warenkorb\Exception\WareNichtGefunden;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Warenkorb\Hinzufuegeergebnis;
use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use App\Web\Bestellung\BestellQuelleWahl;
use App\Web\Seitenwahl;
use Symfony\Component\Uid\Uuid;

/**
 * Aktionen der Weboberfläche auf dem aktuellen Warenkorb (je nach Anmeldung); fachliche Fehler werden zu Meldungen.
 */
final readonly class WarenkorbAktionen
{
    public function __construct(
        private WarenkorbQuelleWahl $quelleWahl,
        private WareRepository $wareRepository,
        private BestellQuelleWahl $bestellQuelleWahl,
    ) {
    }

    /** Gast ohne bestehende Session: 0 (startet keine Session). */
    public function anzahl(): int
    {
        return $this->quelleWahl->aktuelle()->anzahl();
    }

    public function hinzufuegen(Uuid $wareId): WarenkorbMeldung
    {
        if ($this->bestellQuelleWahl->aktuelle()->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        try {
            return match ($this->quelleWahl->aktuelle()->hinzufuegen($wareId)) {
                Hinzufuegeergebnis::Neu => WarenkorbMeldung::Hinzugefuegt,
                Hinzufuegeergebnis::BereitsVorhanden => WarenkorbMeldung::BereitsVorhanden,
            };
        } catch (WareNichtGefunden | WareVerkauft) {
            return WarenkorbMeldung::NichtVerfuegbar;
        } catch (WarenkorbVoll) {
            return WarenkorbMeldung::Voll;
        }
    }

    /** Gast ohne bestehende Session: leere Ansicht (startet keine Session). */
    public function anzeigen(): WarenkorbAnsicht
    {
        return $this->quelleWahl->aktuelle()->anzeigen();
    }

    public function entfernen(Uuid $wareId): WarenkorbMeldung
    {
        if ($this->bestellQuelleWahl->aktuelle()->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        $entfernt = $this->quelleWahl->aktuelle()->entfernen($wareId);

        return $entfernt ? WarenkorbMeldung::Entfernt : WarenkorbMeldung::NichtImWarenkorb;
    }

    public function leeren(): WarenkorbMeldung
    {
        if ($this->bestellQuelleWahl->aktuelle()->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        $this->quelleWahl->aktuelle()->leeren();

        return WarenkorbMeldung::Geleert;
    }

    /**
     * Alternativen derselben Version ohne die Ware selbst und ohne bereits im Warenkorb liegende.
     *
     * @return ?Seite<Ware> null, wenn die Ware nicht im Warenkorb liegt oder unbekannt ist
     */
    public function alternativen(Uuid $wareId, Seitenwahl $seitenwahl): ?Seite
    {
        $quelle = $this->quelleWahl->aktuelle();
        $imKorb = $quelle->wareIds();
        if (!$this->liegtImWarenkorb($quelle, $wareId)) {
            return null;
        }
        $ware = $this->wareRepository->findNachIds([$wareId])[$wareId->toRfc4122()] ?? null;
        if ($ware === null) {
            return null;
        }

        // total bleibt laut Backlog bewusst ungefiltert (Seitenzahl der Version, nicht der gefilterten Items).
        $seite = $this->wareRepository->findeKatalogSeite(
            page: $seitenwahl->seite,
            limit: $seitenwahl->limit,
            sortierung: WarenSortierung::PreisAsc,
            version: $ware->getVersion()->getId(),
        );

        /** @var Seite<Ware> */
        return new Seite(
            items: array_values(array_filter(
                array: $seite->items,
                callback: static fn ($w): bool => !\in_array(
                    needle: $w->getId()->toRfc4122(),
                    haystack: $imKorb,
                    strict: true,
                ),
            )),
            total: $seite->total,
        );
    }

    /** Legt erst die neue Ware hinzu und entfernt dann die alte; schlägt Ersteres fehl, bleibt die alte Position. */
    public function tauschen(Uuid $alt, Uuid $neu): WarenkorbMeldung
    {
        if ($this->bestellQuelleWahl->aktuelle()->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        $quelle = $this->quelleWahl->aktuelle();
        if (!$this->liegtImWarenkorb($quelle, $alt)) {
            return WarenkorbMeldung::NichtImWarenkorb;
        }

        $waren = $this->wareRepository->findNachIds([$alt, $neu]);
        $altWare = $waren[$alt->toRfc4122()] ?? null;
        $neuWare = $waren[$neu->toRfc4122()] ?? null;
        if ($altWare === null || $neuWare === null) {
            return WarenkorbMeldung::NichtVerfuegbar;
        }
        if (!$altWare->getVersion()->getId()->equals($neuWare->getVersion()->getId())) {
            return WarenkorbMeldung::FremdeVersion;
        }

        try {
            if ($quelle->hinzufuegen($neu) === Hinzufuegeergebnis::BereitsVorhanden) {
                return WarenkorbMeldung::BereitsVorhanden;
            }
        } catch (WareNichtGefunden | WareVerkauft) {
            return WarenkorbMeldung::NichtVerfuegbar;
        } catch (WarenkorbVoll) {
            return WarenkorbMeldung::TauschenVoll;
        }

        $quelle->entfernen($alt);

        return WarenkorbMeldung::Getauscht;
    }

    /** Die Ware, falls sie im Warenkorb liegt und noch existiert (Bezug für Anzeige). */
    public function ware(Uuid $wareId): ?Ware
    {
        if (!$this->liegtImWarenkorb($this->quelleWahl->aktuelle(), $wareId)) {
            return null;
        }

        return $this->wareRepository->findNachIds([$wareId])[$wareId->toRfc4122()] ?? null;
    }

    private function liegtImWarenkorb(WarenkorbQuelle $quelle, Uuid $wareId): bool
    {
        return \in_array(needle: $wareId->toRfc4122(), haystack: $quelle->wareIds(), strict: true);
    }
}
