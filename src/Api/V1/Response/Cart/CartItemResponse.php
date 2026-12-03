<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Cart;

use App\Api\V1\SerializerGroups;
use App\Cart\View\CartItemView;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

// `aktuellerPreis` and `ware` are always included (null possible); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['aktuellerPreis', 'ware'])]
final readonly class CartItemResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CART])]
        public string $id,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('wareId')]
        public string $articleId,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'Preis in Cent beim Hinzufügen')]
        #[SerializedName('preisSnapshot')]
        public int $priceSnapshot,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'Aktueller Warenpreis in Cent; null, wenn die Ware unbekannt ist')]
        #[SerializedName('aktuellerPreis')]
        public ?int $currentPrice,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('preisAbweichung')]
        public bool $priceChanged,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'false, wenn die Ware verkauft oder gelöscht ist')]
        #[SerializedName('verfuegbar')]
        public bool $available,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'true, wenn die Ware aktuell von einer fremden Bestellung gesperrt ist')]
        #[SerializedName('gesperrt')]
        public bool $reservedByOther,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'true, wenn die Ware aktuell von der eigenen laufenden Bestellung gesperrt ist')]
        #[SerializedName('inEigenerBestellung')]
        public bool $inOwnOrder,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('hinzugefuegtAm')]
        public string $addedAt,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('ware')]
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
