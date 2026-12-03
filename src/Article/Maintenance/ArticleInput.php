<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Article\ArticleCondition;

/** Input for creating or changing an article, independent of the input channel (API, web). */
final readonly class ArticleInput
{
    /**
     * @param int                              $price            in Cent
     * @param list<ProductAttributeValueInput> $attributeValues
     */
    public function __construct(
        public string $productVersionId,
        public string $colorId,
        public ArticleCondition $condition,
        public int $price,
        public string $description,
        public array $attributeValues = [],
    ) {
    }
}
