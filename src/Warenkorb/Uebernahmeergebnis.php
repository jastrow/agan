<?php

declare(strict_types=1);

namespace App\Warenkorb;

use Symfony\Component\Uid\Uuid;

final readonly class Uebernahmeergebnis
{
    /**
     * @param list<Uuid> $uebernommen auch bereits vorhandene Waren
     * @param list<Ablehnung> $abgelehnt
     */
    public function __construct(
        public array $uebernommen,
        public array $abgelehnt,
    ) {
    }

    public function hatAblehnungen(): bool
    {
        return $this->abgelehnt !== [];
    }

    /**
     * Skalare Darstellung der Ablehnungen (z. B. für Flash-Messages in der Session).
     *
     * @return list<array{wareId: string, grund: string}>
     */
    public function toArray(): array
    {
        return array_map(
            callback: static fn (Ablehnung $a): array => [
                'wareId' => $a->wareId->toRfc4122(),
                'grund' => $a->grund->value,
            ],
            array: $this->abgelehnt,
        );
    }
}
