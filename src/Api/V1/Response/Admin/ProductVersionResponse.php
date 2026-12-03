<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\ProductVersion;
use OpenApi\Attributes as OA;

// `deletedAt` is always included (null for active entries); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['deletedAt'])]
final readonly class ProductVersionResponse
{
    public function __construct(
        public string $id,
        public string $name,
        public ReferenceResponse $productModel,
        public ?string $deletedAt,
    ) {
    }

    public static function fromEntity(ProductVersion $productVersion): self
    {
        return new self(
            id: $productVersion->getId()->toRfc4122(),
            name: $productVersion->getName(),
            productModel: ReferenceResponse::fromEntity($productVersion->getProductModel()),
            deletedAt: $productVersion->getDeletedAt()?->format(\DATE_ATOM),
        );
    }
}
