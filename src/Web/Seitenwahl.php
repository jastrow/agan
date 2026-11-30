<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\HttpFoundation\Request;

/**
 * Seitennummer und Seitengröße einer paginierten Weboberfläche.
 */
final readonly class Seitenwahl
{
    public const int LIMIT = 20;
    public const int MAX_SEITE = 1000;

    public function __construct(public int $seite, public int $limit = self::LIMIT)
    {
    }

    public static function ausRequest(Request $request): self
    {
        return new self(max(1, min(self::MAX_SEITE, $request->query->getInt(key: 'page', default: 1))));
    }

    public function seitenAnzahl(int $total): int
    {
        return max(1, (int) ceil($total / $this->limit));
    }
}
