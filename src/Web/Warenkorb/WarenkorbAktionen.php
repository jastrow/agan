<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

use App\Repository\Seite;
use App\Repository\WareRepository;
use App\Ware\WarenSortierung;
use App\Ware\WareVerkauft;
use App\Warenkorb\Exception\WareNichtGefunden;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Warenkorb\Hinzufuegeergebnis;
use App\Warenkorb\SessionWarenkorb;
use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use App\Web\BestehendeSitzung;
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
            return new WarenkorbAnsicht([], 0, 0);
        }

        return $this->warenkorb->anzeigen();
    }

    public function entfernen(Uuid $wareId): WarenkorbMeldung
    {
        if (!$this->sitzung->vorhanden()) {
            return WarenkorbMeldung::NichtImWarenkorb;
        }

        return $this->warenkorb->entfernen($wareId) ? WarenkorbMeldung::Entfernt : WarenkorbMeldung::NichtImWarenkorb;
    }

    public function leeren(): WarenkorbMeldung
    {
        if ($this->sitzung->vorhanden()) {
            $this->warenkorb->leeren();
        }

        return WarenkorbMeldung::Geleert;
    }

    /**
     * Alternativen derselben Version ohne die Ware selbst und ohne bereits im Warenkorb liegende.
     *
     * @return ?Seite<\App\Entity\Ware> null, wenn die Ware nicht im Warenkorb liegt oder unbekannt ist
     */
    public function alternativen(Uuid $wareId, Seitenwahl $seitenwahl): ?Seite
    {
        if (!$this->sitzung->vorhanden()) {
            return null;
        }

        $imKorb = array_map(static fn ($p): string => $p->wareId->toRfc4122(), $this->warenkorb->positionen());
        if (!\in_array($wareId->toRfc4122(), $imKorb, true)) {
            return null;
        }
        $ware = $this->wareRepository->findNachIds([$wareId])[$wareId->toRfc4122()] ?? null;
        if ($ware === null) {
            return null;
        }

        $seite = $this->wareRepository->findeKatalogSeite(
            $seitenwahl->seite,
            $seitenwahl->limit,
            WarenSortierung::PreisAsc,
            version: $ware->getVersion()->getId(),
        );

        /** @var Seite<\App\Entity\Ware> */
        return new Seite(
            array_values(array_filter(
                $seite->items,
                static fn ($w): bool => !\in_array($w->getId()->toRfc4122(), $imKorb, true),
            )),
            $seite->total,
        );
    }

    /** Legt erst die neue Ware hinzu und entfernt dann die alte; schlägt Ersteres fehl, bleibt die alte Position. */
    public function tauschen(Uuid $alt, Uuid $neu): WarenkorbMeldung
    {
        if (!$this->sitzung->vorhanden()) {
            return WarenkorbMeldung::NichtImWarenkorb;
        }
        $imKorb = array_map(static fn ($p): string => $p->wareId->toRfc4122(), $this->warenkorb->positionen());
        if (!\in_array($alt->toRfc4122(), $imKorb, true)) {
            return WarenkorbMeldung::NichtImWarenkorb;
        }

        $waren = $this->wareRepository->findNachIds([$alt, $neu]);
        $altWare = $waren[$alt->toRfc4122()] ?? null;
        $neuWare = $waren[$neu->toRfc4122()] ?? null;
        if ($altWare === null || $neuWare === null || $neuWare->isGeloescht() || $neuWare->isVerkauft()) {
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
}
