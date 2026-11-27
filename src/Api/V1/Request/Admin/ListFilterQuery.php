<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

/**
 * Filter der Stammdaten-Listen: standardmäßig nur aktive Einträge, `geloescht=true` nur gelöschte.
 */
final readonly class ListFilterQuery
{
    public function __construct(public bool $geloescht = false)
    {
    }
}
