<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Api\V1\SerializerGroups;
use App\Entity\ProductAttributeValue;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

// `unit` is always included (null possible); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['unit'])]
final readonly class ProductAttributeValueResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CATALOG])]
        public string $productAttributeId,
        #[Groups([SerializerGroups::CATALOG])]
        public string $name,
        #[OA\Property(oneOf: [new OA\Schema(type: 'integer'), new OA\Schema(type: 'string')])]
        #[Groups([SerializerGroups::CATALOG])]
        public int|string $value,
        #[Groups([SerializerGroups::CATALOG])]
        public ?string $unit,
    ) {
    }

    public static function fromEntity(ProductAttributeValue $value): self
    {
        $productAttribute = $value->getProductAttribute();

        return new self(
            productAttributeId: $productAttribute->getId()->toRfc4122(),
            name: $productAttribute->getName(),
            value: $value->getValue(),
            unit: $productAttribute->getUnit(),
        );
    }
}
