<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Catalog;

use App\Api\V1\Response\Admin\ReferenceResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\ProductModel;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class CatalogProductModelResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CATALOG])]
        public string $id,
        #[Groups([SerializerGroups::CATALOG])]
        public string $name,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('hersteller')]
        public ReferenceResponse $manufacturer,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('warentyp')]
        public ReferenceResponse $productType,
    ) {
    }

    public static function fromEntity(ProductModel $productModel): self
    {
        return new self(
            id: $productModel->getId()->toRfc4122(),
            name: $productModel->getName(),
            manufacturer: ReferenceResponse::fromEntity($productModel->getManufacturer()),
            productType: ReferenceResponse::fromEntity($productModel->getProductType()),
        );
    }
}
