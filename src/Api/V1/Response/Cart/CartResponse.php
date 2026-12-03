<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Cart;

use App\Api\V1\SerializerGroups;
use App\Cart\View\OwnCart;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class CartResponse
{
    /**
     * @param list<CartItemResponse> $items
     */
    public function __construct(
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(format: 'uuid')]
        public string $id,
        #[Groups([SerializerGroups::CART])]
        #[SerializedName('positionen')]
        public array $items,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'Summe der Snapshot-Preise verfügbarer Positionen in Cent')]
        #[SerializedName('summe')]
        public int $total,
        #[Groups([SerializerGroups::CART])]
        #[OA\Property(description: 'Anzahl aller Positionen')]
        #[SerializedName('anzahl')]
        public int $count,
    ) {
    }

    public static function fromOwnCart(OwnCart $cart): self
    {
        $view = $cart->view;

        return new self(
            id: $cart->id->toRfc4122(),
            items: array_map(callback: CartItemResponse::fromView(...), array: $view->items),
            total: $view->total,
            count: $view->count,
        );
    }
}
