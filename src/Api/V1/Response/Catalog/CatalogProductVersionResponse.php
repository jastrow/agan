<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Catalog;

use App\Api\V1\Response\Admin\ReferenceResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\ProductVersion;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class CatalogProductVersionResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CATALOG])]
        public string $id,
        #[Groups([SerializerGroups::CATALOG])]
        public string $name,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('modell')]
        public ReferenceResponse $productModel,
    ) {
    }

    public static function fromEntity(ProductVersion $productVersion): self
    {
        return new self(
            id: $productVersion->getId()->toRfc4122(),
            name: $productVersion->getName(),
            productModel: ReferenceResponse::fromEntity($productVersion->getProductModel()),
        );
    }
}
