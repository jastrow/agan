<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

/** Filter of the article list: `deleted` as for master data, `sold` optional (null = all). */
final readonly class ArticleListFilterQuery
{
    public function __construct(
        public bool $deleted = false,
        public ?bool $sold = null,
    ) {
    }
}
