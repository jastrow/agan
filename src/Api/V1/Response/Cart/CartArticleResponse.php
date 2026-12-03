<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Cart;

use App\Api\V1\Response\Admin\ReferenceResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\Article;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

/** Short info about the article of a CartItem. */
final readonly class CartArticleResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('hersteller')]
        public ReferenceResponse $manufacturer,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('modell')]
        public ReferenceResponse $productModel,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('version')]
        public ReferenceResponse $productVersion,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('farbe')]
        public ReferenceResponse $color,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('zustand')]
        public string $condition,
    ) {
    }

    public static function fromEntity(Article $article): self
    {
        return new self(
            manufacturer: ReferenceResponse::fromEntity($article->getManufacturer()),
            productModel: ReferenceResponse::fromEntity($article->getProductModel()),
            productVersion: ReferenceResponse::fromEntity($article->getProductVersion()),
            color: ReferenceResponse::fromEntity($article->getColor()),
            condition: $article->getCondition()->value,
        );
    }
}
