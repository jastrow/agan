<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Cart;

use App\Api\V1\SerializerGroups;
use App\Cart\View\CartItemView;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

// `currentPrice` and `article` are always included (null possible); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['currentPrice', 'article'])]
final readonly class CartItemResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CART])]
        public string $id,
        #[Groups([SerializerGroups::CART])]
        public string $articleId,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'Preis in Cent beim Hinzufügen')]
        public int $priceSnapshot,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'Aktueller Warenpreis in Cent; null, wenn die Ware unbekannt ist')]
        public ?int $currentPrice,
        #[Groups([SerializerGroups::CART])]
        public bool $priceChanged,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'false, wenn die Ware verkauft oder gelöscht ist')]
        public bool $available,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'true, wenn die Ware aktuell von einer fremden Bestellung gesperrt ist')]
        public bool $reservedByOther,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'true, wenn die Ware aktuell von der eigenen laufenden Bestellung gesperrt ist')]
        public bool $inOwnOrder,
        #[Groups([SerializerGroups::CART])]
        public string $addedAt,
        #[Groups([SerializerGroups::CART])]
        public ?CartArticleResponse $article,
    ) {
    }

    public static function fromView(CartItemView $item): self
    {
        $article = $item->article;

        return new self(
            id: ($item->itemId ?? throw new \LogicException('Position ohne Id.'))->toRfc4122(),
            articleId: $item->articleId->toRfc4122(),
            priceSnapshot: $item->priceSnapshot,
            currentPrice: $item->currentPrice,
            priceChanged: $item->priceChanged,
            available: $item->available,
            reservedByOther: $item->reservedByOther,
            inOwnOrder: $item->inOwnOrder,
            addedAt: $item->addedAt->format(\DATE_ATOM),
            article: $article === null ? null : CartArticleResponse::fromEntity($article),
        );
    }
}
