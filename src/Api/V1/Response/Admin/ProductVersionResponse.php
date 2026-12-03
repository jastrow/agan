<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\ProductVersion;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\SerializedName;

// `geloeschtAm` is always included (null for active entries); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['geloeschtAm'])]
final readonly class ProductVersionResponse
{
    public function __construct(
        public string $id,
        public string $name,
        #[SerializedName('modell')]
        public ReferenceResponse $productModel,
        #[SerializedName('geloeschtAm')]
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
