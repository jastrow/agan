<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\ProductAttribute;
use OpenApi\Attributes as OA;

// `unit` and `deletedAt` are always included (null possible); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['unit', 'deletedAt'])]
final readonly class ProductAttributeResponse
{
    public function __construct(
        public string $id,
        public string $name,
        public ReferenceResponse $productType,
        public string $dataType,
        public ?string $unit,
        public bool $required,
        public ?string $deletedAt,
    ) {
    }

    public static function fromEntity(ProductAttribute $productAttribute): self
    {
        return new self(
            id: $productAttribute->getId()->toRfc4122(),
            name: $productAttribute->getName(),
            productType: ReferenceResponse::fromEntity($productAttribute->getProductType()),
            dataType: $productAttribute->getDataType()->value,
            unit: $productAttribute->getUnit(),
            required: $productAttribute->isRequired(),
            deletedAt: $productAttribute->getDeletedAt()?->format(\DATE_ATOM),
        );
    }
}
