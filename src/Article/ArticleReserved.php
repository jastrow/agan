<?php

declare(strict_types=1);

namespace App\Article;

/** An article reserved by a running order can neither be changed in price nor deleted. */
final class ArticleReserved extends \DomainException
{
    private function __construct(string $message, public readonly \DateTimeImmutable $reservedUntil)
    {
        parent::__construct($message);
    }

    public static function forPriceChange(\DateTimeImmutable $reservedUntil): self
    {
        return new self(message: \sprintf(
            'Der Preis kann nicht geändert werden, solange die Ware gesperrt ist (reservedUntil: %s).',
            $reservedUntil->format(\DATE_ATOM),
        ), reservedUntil: $reservedUntil);
    }

    public static function forDeletion(\DateTimeImmutable $reservedUntil): self
    {
        return new self(message: \sprintf(
            'Die Ware kann nicht gelöscht werden, solange sie gesperrt ist (reservedUntil: %s).',
            $reservedUntil->format(\DATE_ATOM),
        ), reservedUntil: $reservedUntil);
    }
}
