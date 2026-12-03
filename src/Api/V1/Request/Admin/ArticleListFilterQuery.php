<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use Symfony\Component\Serializer\Attribute\SerializedName;

/** Filter of the article list: `geloescht` as for master data, `verkauft` optional (null = all). */
final readonly class ArticleListFilterQuery
{
    public function __construct(
        #[SerializedName('geloescht')]
        public bool $deleted = false,
        #[SerializedName('verkauft')]
        public ?bool $sold = null,
    ) {
    }
}
