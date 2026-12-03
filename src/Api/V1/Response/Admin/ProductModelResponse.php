<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\ProductModel;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\SerializedName;

// `geloeschtAm` is always included (null for active entries); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['geloeschtAm'])]
final readonly class ProductModelResponse
{
    public function __construct(
        public string $id,
        public string $name,
        #[SerializedName('hersteller')]
        public ReferenceResponse $manufacturer,
        #[SerializedName('warentyp')]
        public ReferenceResponse $productType,
        #[SerializedName('geloeschtAm')]
        public ?string $deletedAt,
    ) {
    }

    public static function fromEntity(ProductModel $productModel): self
    {
        return new self(
            id: $productModel->getId()->toRfc4122(),
            name: $productModel->getName(),
            manufacturer: ReferenceResponse::fromEntity($productModel->getManufacturer()),
            productType: ReferenceResponse::fromEntity($productModel->getProductType()),
            deletedAt: $productModel->getDeletedAt()?->format(\DATE_ATOM),
        );
    }
}
