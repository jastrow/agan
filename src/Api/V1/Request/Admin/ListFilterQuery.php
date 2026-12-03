<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

/** Filter of the master data lists: by default only active entries, `deleted=true` only deleted ones. */
final readonly class ListFilterQuery
{
    public function __construct(
        public bool $deleted = false,
    ) {
    }
}
