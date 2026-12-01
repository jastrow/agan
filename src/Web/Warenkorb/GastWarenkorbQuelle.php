<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use App\Warenkorb\Hinzufuegeergebnis;
use App\Warenkorb\SessionWarenkorb;
use App\Warenkorb\UebernahmePosition;
use App\Web\BestehendeSitzung;
use Symfony\Component\Uid\Uuid;

/**
 * Gast-Warenkorb in der Session. Lesende Zugriffe starten ohne bestehende Session keine neue.
 */
final readonly class GastWarenkorbQuelle implements WarenkorbQuelle
{
    public function __construct(
        private SessionWarenkorb $warenkorb,
        private BestehendeSitzung $sitzung,
    ) {
    }

    public function anzahl(): int
    {
        if (!$this->sitzung->vorhanden()) {
            return 0;
        }

        return \count($this->warenkorb->positionen());
    }

    public function anzeigen(): WarenkorbAnsicht
    {
        if (!$this->sitzung->vorhanden()) {
            return new WarenkorbAnsicht(positionen: [], summe: 0, anzahl: 0);
        }

        return $this->warenkorb->anzeigen();
    }

    public function wareIds(): array
    {
        if (!$this->sitzung->vorhanden()) {
            return [];
        }

        return array_map(
            callback: static fn (UebernahmePosition $p): string => $p->wareId->toRfc4122(),
            array: $this->warenkorb->positionen(),
        );
    }

    public function hinzufuegen(Uuid $wareId): Hinzufuegeergebnis
    {
        return $this->warenkorb->hinzufuegen($wareId);
    }

    public function entfernen(Uuid $wareId): bool
    {
        if (!$this->sitzung->vorhanden()) {
            return false;
        }

        return $this->warenkorb->entfernen($wareId);
    }

    public function leeren(): void
    {
        if ($this->sitzung->vorhanden()) {
            $this->warenkorb->leeren();
        }
    }
}
