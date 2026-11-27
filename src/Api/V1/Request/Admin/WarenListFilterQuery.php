<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

/**
 * Filter der Waren-Liste: `geloescht` wie bei Stammdaten, `verkauft` optional (null = alle).
 */
final readonly class WarenListFilterQuery
{
    public function __construct(
        public bool $geloescht = false,
        public ?bool $verkauft = null,
    ) {
    }
}
