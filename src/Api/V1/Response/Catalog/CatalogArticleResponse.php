<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Catalog;

use App\Api\V1\Response\Admin\ProductAttributeValueResponse;
use App\Api\V1\Response\Admin\ReferenceResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\Article;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class CatalogArticleResponse
{
    /**
     * @param list<ProductAttributeValueResponse> $attributeValues
     */
    public function __construct(
        #[Groups([SerializerGroups::CATALOG])]
        public string $id,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('warentyp')]
        public ReferenceResponse $productType,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('hersteller')]
        public ReferenceResponse $manufacturer,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('modell')]
        public ReferenceResponse $productModel,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('version')]
        public ReferenceResponse $productVersion,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('farbe')]
        public ReferenceResponse $color,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('zustand')]
        public string $condition,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('preis')]
        public int $price,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('beschreibung')]
        public string $description,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('eingestelltAm')]
        public string $listedAt,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('locked')]
        public bool $reserved,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('verkauft')]
        public bool $sold,
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('eigenschaftswerte')]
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
