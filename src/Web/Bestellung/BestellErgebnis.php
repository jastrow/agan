<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

/**
 * Ausgang einer Bestell-Aktion: Zielroute, Flash-Meldungen oder (bei Drosselung) die Wartezeit in Sekunden.
 */
final readonly class BestellErgebnis
{
    /**
     * @param list<array{typ: string, text: string}> $meldungen
     */
    public function __construct(
        public string $route,
        public array $meldungen = [],
        public ?int $retryAfter = null,
        public ?Bestaetigung $bestaetigung = null,
    ) {
    }
}
