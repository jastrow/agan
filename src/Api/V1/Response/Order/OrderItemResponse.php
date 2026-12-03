<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Order;

use App\Api\V1\SerializerGroups;
use App\Entity\OrderItem;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class OrderItemResponse
{
    public function __construct(
        #[Groups([SerializerGroups::ORDER])]
        public string $articleId,
        #[Groups([SerializerGroups::ORDER])]
        #[OA\Property(description: 'Preis-Snapshot in Cent aus dem Warenkorb beim Hinzufügen (Anzeige)')]
        public int $priceSnapshot,
        #[Groups([SerializerGroups::ORDER])]
        #[OA\Property(description: 'Verbindlicher Preis in Cent zum Bestellstart')]
        public int $orderPrice,
        #[Groups([SerializerGroups::ORDER])]
        #[OA\Property(
            description: 'true, wenn Snapshot und Bestellpreis verschieden sind '
                . '(im Warenkorb: Snapshot und aktueller Preis)',
        )]
        public bool $priceChanged,
    ) {
    }

    public static function fromEntity(OrderItem $item): self
    {
        return new self(
            articleId: $item->getArticle()->getId()->toRfc4122(),
            priceSnapshot: $item->getCartPrice(),
            orderPrice: $item->getPrice(),
            priceChanged: $item->getCartPrice() !== $item->getPrice(),
        );
    }
}
