<?php

declare(strict_types=1);

namespace App\Ware;

/**
 * Eine durch eine laufende Bestellung gesperrte Ware ist weder im Preis änderbar noch löschbar.
 */
final class WareGesperrt extends \DomainException
{
    private function __construct(string $meldung, public readonly \DateTimeImmutable $lockedUntil)
    {
        parent::__construct($meldung);
    }

    public static function fuerPreisaenderung(\DateTimeImmutable $lockedUntil): self
    {
        return new self(meldung: \sprintf(
            'Der Preis kann nicht geändert werden, solange die Ware gesperrt ist (lockedUntil: %s).',
            $lockedUntil->format(\DATE_ATOM),
        ), lockedUntil: $lockedUntil);
    }

    public static function fuerLoeschen(\DateTimeImmutable $lockedUntil): self
    {
        return new self(meldung: \sprintf(
            'Die Ware kann nicht gelöscht werden, solange sie gesperrt ist (lockedUntil: %s).',
            $lockedUntil->format(\DATE_ATOM),
        ), lockedUntil: $lockedUntil);
    }
}
