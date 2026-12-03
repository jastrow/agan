<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Catalog;

use App\Api\V1\Response\Admin\ProductAttributeValueResponse;
use App\Api\V1\Response\Admin\ReferenceResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\Article;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class CatalogArticleResponse
{
    /**
     * @param list<ProductAttributeValueResponse> $attributeValues
     */
    public function __construct(
        #[Groups([SerializerGroups::CATALOG])]
        public string $id,
        #[Groups([SerializerGroups::CATALOG])]
        public ReferenceResponse $productType,
        #[Groups([SerializerGroups::CATALOG])]
        public ReferenceResponse $manufacturer,
        #[Groups([SerializerGroups::CATALOG])]
        public ReferenceResponse $productModel,
        #[Groups([SerializerGroups::CATALOG])]
        public ReferenceResponse $productVersion,
        #[Groups([SerializerGroups::CATALOG])]
        public ReferenceResponse $color,
        #[Groups([SerializerGroups::CATALOG])]
        public string $condition,
        #[Groups([SerializerGroups::CATALOG])]
        public int $price,
        #[Groups([SerializerGroups::CATALOG])]
        public string $description,
        #[Groups([SerializerGroups::CATALOG])]
        public string $listedAt,
        #[Groups([SerializerGroups::CATALOG])]
        public bool $reserved,
        #[Groups([SerializerGroups::CATALOG])]
        public bool $sold,
        #[Groups([SerializerGroups::CATALOG])]
        public array $attributeValues,
    ) {
    }

    public static function fromEntity(Article $article, \DateTimeImmutable $now): self
    {
        return new self(
            id: $article->getId()->toRfc4122(),
            productType: ReferenceResponse::fromEntity($article->getProductType()),
            manufacturer: ReferenceResponse::fromEntity($article->getManufacturer()),
            productModel: ReferenceResponse::fromEntity($article->getProductModel()),
            productVersion: ReferenceResponse::fromEntity($article->getProductVersion()),
            color: ReferenceResponse::fromEntity($article->getColor()),
            condition: $article->getCondition()->value,
            price: $article->getPrice(),
            description: $article->getDescription(),
            listedAt: $article->getListedAt()->format(\DATE_ATOM),
            reserved: $article->isReserved($now),
            sold: $article->isSold(),
            attributeValues: array_map(
                callback: ProductAttributeValueResponse::fromEntity(...),
                array: $article->attributeValuesByName(),
            ),
        );
    }
}
