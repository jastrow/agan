<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Order;

use App\Api\V1\SerializerGroups;
use App\Entity\Order;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

// `abgeschlossenAm` is always included (null possible); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['abgeschlossenAm'])]
final readonly class OrderResponse
{
    /**
     * @param list<OrderItemResponse> $items
     */
    public function __construct(
        #[Groups([SerializerGroups::ORDER])]
        public string $id,
        #[Groups([SerializerGroups::ORDER])]
        #[OA\Property(enum: ['in_bestellung', 'bestellt', 'abgebrochen'])]
        public string $status,
        #[Groups([SerializerGroups::ORDER])]
        #[SerializedName('erstelltAm')]
        public string $createdAt,
        #[Groups([SerializerGroups::ORDER])]
        #[OA\Property(description: 'Ende der Sperre und des Bestellvorgangs')]
        #[SerializedName('lockedUntil')]
        public string $reservedUntil,
        #[Groups([SerializerGroups::ORDER])]
        #[OA\Property(description: 'Zeitpunkt von Abschluss oder Abbruch; null, solange die Bestellung läuft')]
        #[SerializedName('abgeschlossenAm')]
        public ?string $completedAt,
        #[Groups([SerializerGroups::ORDER])]
        #[OA\Property(description: 'Summe der Bestellpreise in Cent')]
        #[SerializedName('summe')]
        public int $total,
        #[Groups([SerializerGroups::ORDER])]
        #[SerializedName('positionen')]
        public array $items,
    ) {
    }

    public static function fromEntity(Order $order): self
    {
        return new self(
            id: $order->getId()->toRfc4122(),
            status: $order->getStatus()->value,
            createdAt: $order->getCreatedAt()->format(\DATE_ATOM),
            reservedUntil: $order->getExpiresAt()->format(\DATE_ATOM),
            completedAt: $order->getCompletedAt()?->format(\DATE_ATOM),
            total: $order->getTotal(),
            items: array_values(array_map(
                callback: OrderItemResponse::fromEntity(...),
                array: $order->getItems()->toArray(),
            )),
        );
    }
}
