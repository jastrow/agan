<?php

declare(strict_types=1);

namespace App\Ware;

use App\Api\Problem\ProblemDetailsErweiterungInterface;
use App\Api\Problem\ProblemType;

/**
 * Eine durch eine laufende Bestellung gesperrte Ware ist weder im Preis änderbar noch löschbar.
 */
final class WareGesperrt extends \DomainException implements ProblemDetailsErweiterungInterface
{
    private function __construct(private readonly string $detail)
    {
        parent::__construct(ProblemType::WareGesperrt->title());
    }

    public static function fuerPreisaenderung(\DateTimeImmutable $lockedUntil): self
    {
        return new self(\sprintf(
            'Der Preis kann nicht geändert werden, solange die Ware gesperrt ist (lockedUntil: %s).',
            $lockedUntil->format(\DATE_ATOM),
        ));
    }

    public static function fuerLoeschen(\DateTimeImmutable $lockedUntil): self
    {
        return new self(\sprintf(
            'Die Ware kann nicht gelöscht werden, solange sie gesperrt ist (lockedUntil: %s).',
            $lockedUntil->format(\DATE_ATOM),
        ));
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::WareGesperrt;
    }

    public function getProblemErweiterungen(): array
    {
        // `detail` ist ein Standardfeld von RFC 9457; die Factory übernimmt Erweiterungen unverändert in den Körper.
        return ['detail' => $this->detail];
    }
}
