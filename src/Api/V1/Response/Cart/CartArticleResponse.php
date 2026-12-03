<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Cart;

use App\Api\V1\Response\Admin\ReferenceResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\Article;
use Symfony\Component\Serializer\Attribute\Groups;

/** Short info about the article of a CartItem. */
final readonly class CartArticleResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CART])]
        public ReferenceResponse $manufacturer,
        #[Groups([SerializerGroups::CART])]
        public ReferenceResponse $productModel,
        #[Groups([SerializerGroups::CART])]
        public ReferenceResponse $productVersion,
        #[Groups([SerializerGroups::CART])]
        public ReferenceResponse $color,
        #[Groups([SerializerGroups::CART])]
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
