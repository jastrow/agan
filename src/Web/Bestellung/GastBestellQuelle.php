<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Bestellung\BestellDrosselung;
use App\Bestellung\GastBestellungSitzung;
use App\Bestellung\SessionBestellung;
use App\Entity\Bestellung;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * Bestellung des Gastes dieser Session; Lesen startet keine Session.
 */
final readonly class GastBestellQuelle implements BestellQuelle
{
    public function __construct(
        private LaufendeGastBestellung $laufende,
        private GastBestellungSitzung $bestellId,
        private SessionBestellung $bestellung,
    ) {
    }

    public function lage(): BestellLage
    {
        return $this->laufende->lage();
    }

    public function laeuft(): bool
    {
        return $this->laufende->laeuft();
    }

    public function laufendeId(): ?Uuid
    {
        return $this->bestellId->id();
    }

    public function starten(): Bestellung
    {
        return $this->bestellung->starten();
    }

    public function abschliessen(Uuid $id): Bestellung
    {
        return $this->bestellung->abschliessen($id);
    }

    public function abbrechen(Uuid $id): void
    {
        $this->bestellung->abbrechen($id);
    }

    public function vergessen(): void
    {
        $this->bestellId->vergessen();
    }

    public function drosselSchluessel(Request $request): string
    {
        return BestellDrosselung::schluesselFuerIp($request->getClientIp() ?? 'unbekannt');
    }
}
