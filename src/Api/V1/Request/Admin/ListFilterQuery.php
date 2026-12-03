<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use Symfony\Component\Serializer\Attribute\SerializedName;

/** Filter of the master data lists: by default only active entries, `geloescht=true` only deleted ones. */
final readonly class ListFilterQuery
{
    public function __construct(
        #[SerializedName('geloescht')]
        public bool $deleted = false,
    ) {
    }
}
