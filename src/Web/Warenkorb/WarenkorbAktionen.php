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
use App\Warenkorb\SessionWarenkorb;
use App\Warenkorb\UebernahmePosition;
use App\Web\BestehendeSitzung;
use App\Web\Bestellung\LaufendeGastBestellung;
use App\Web\Seitenwahl;
use Symfony\Component\Uid\Uuid;

/**
 * Aktionen der Weboberfläche auf dem Gast-Warenkorb; fachliche Fehler werden zu Meldungen.
 */
final readonly class WarenkorbAktionen
{
    public function __construct(
        private SessionWarenkorb $warenkorb,
        private BestehendeSitzung $sitzung,
        private WareRepository $wareRepository,
        private LaufendeGastBestellung $laufendeBestellung,
    ) {
    }

    /** Ohne bestehende Session 0 (startet keine Session). */
    public function anzahl(): int
    {
        if (!$this->sitzung->vorhanden()) {
            return 0;
        }

        return \count($this->warenkorb->positionen());
    }

    public function hinzufuegen(Uuid $wareId): WarenkorbMeldung
    {
        if ($this->laufendeBestellung->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        try {
            return match ($this->warenkorb->hinzufuegen($wareId)) {
                Hinzufuegeergebnis::Neu => WarenkorbMeldung::Hinzugefuegt,
                Hinzufuegeergebnis::BereitsVorhanden => WarenkorbMeldung::BereitsVorhanden,
            };
        } catch (WareNichtGefunden | WareVerkauft) {
            return WarenkorbMeldung::NichtVerfuegbar;
        } catch (WarenkorbVoll) {
            return WarenkorbMeldung::Voll;
        }
    }

    /** Ohne bestehende Session eine leere Ansicht (startet keine Session). */
    public function anzeigen(): WarenkorbAnsicht
    {
        if (!$this->sitzung->vorhanden()) {
            return new WarenkorbAnsicht(positionen: [], summe: 0, anzahl: 0);
        }

        return $this->warenkorb->anzeigen();
    }

    public function entfernen(Uuid $wareId): WarenkorbMeldung
    {
        if ($this->laufendeBestellung->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        if (!$this->sitzung->vorhanden()) {
            return WarenkorbMeldung::NichtImWarenkorb;
        }

        return $this->warenkorb->entfernen($wareId) ? WarenkorbMeldung::Entfernt : WarenkorbMeldung::NichtImWarenkorb;
    }

    public function leeren(): WarenkorbMeldung
    {
        if ($this->laufendeBestellung->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        if ($this->sitzung->vorhanden()) {
            $this->warenkorb->leeren();
        }

        return WarenkorbMeldung::Geleert;
    }

    /**
     * Alternativen derselben Version ohne die Ware selbst und ohne bereits im Warenkorb liegende.
     *
     * @return ?Seite<Ware> null, wenn die Ware nicht im Warenkorb liegt oder unbekannt ist
     */
    public function alternativen(Uuid $wareId, Seitenwahl $seitenwahl): ?Seite
    {
        if (!$this->sitzung->vorhanden()) {
            return null;
        }

        if (!$this->liegtImWarenkorb($wareId)) {
            return null;
        }
        $ware = $this->wareRepository->findNachIds([$wareId])[$wareId->toRfc4122()] ?? null;
        if ($ware === null) {
            return null;
        }
        $imKorb = $this->idsImWarenkorb();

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
        if ($this->laufendeBestellung->laeuft()) {
            return WarenkorbMeldung::Gesperrt;
        }

        if (!$this->sitzung->vorhanden()) {
            return WarenkorbMeldung::NichtImWarenkorb;
        }
        if (!$this->liegtImWarenkorb($alt)) {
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
            if ($this->warenkorb->hinzufuegen($neu) === Hinzufuegeergebnis::BereitsVorhanden) {
                return WarenkorbMeldung::BereitsVorhanden;
            }
        } catch (WareNichtGefunden | WareVerkauft) {
            return WarenkorbMeldung::NichtVerfuegbar;
        } catch (WarenkorbVoll) {
            return WarenkorbMeldung::TauschenVoll;
        }

        $this->warenkorb->entfernen($alt);

        return WarenkorbMeldung::Getauscht;
    }

    /** Die Ware, falls sie im Warenkorb liegt und noch existiert (Bezug für Anzeige). */
    public function ware(Uuid $wareId): ?Ware
    {
        if (!$this->sitzung->vorhanden() || !$this->liegtImWarenkorb($wareId)) {
            return null;
        }

        return $this->wareRepository->findNachIds([$wareId])[$wareId->toRfc4122()] ?? null;
    }

    /** @return list<string> */
    private function idsImWarenkorb(): array
    {
        return array_map(
            callback: static fn (UebernahmePosition $p): string => $p->wareId->toRfc4122(),
            array: $this->warenkorb->positionen(),
        );
    }

    private function liegtImWarenkorb(Uuid $wareId): bool
    {
        return \in_array(needle: $wareId->toRfc4122(), haystack: $this->idsImWarenkorb(), strict: true);
    }
}
