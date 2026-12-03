<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

/** A product attribute value in the article input: attribute UUID and value (number or text). */
final readonly class ProductAttributeValueInput
{
    public function __construct(
        public string $productAttributeId,
        public int|string $value,
    ) {
    }
}
