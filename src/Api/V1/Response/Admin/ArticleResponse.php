<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Article;
use OpenApi\Attributes as OA;

// Nullable fields are always included (null possible); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['reservedUntil', 'reservedByOrderId', 'soldAt', 'orderId', 'deletedAt'])]
final readonly class ArticleResponse
{
    /**
     * @param list<ProductAttributeValueResponse> $attributeValues
     */
    public function __construct(
        public string $id,
        public ReferenceResponse $productVersion,
        public ReferenceResponse $productModel,
        public ReferenceResponse $manufacturer,
        public ReferenceResponse $productType,
        public ReferenceResponse $color,
        public string $condition,
        public int $price,
        public string $description,
        public array $attributeValues,
        public string $listedAt,
        public string $updatedAt,
        public int $revision,
        #[OA\Property(description: 'Abgeleitet: reservedUntil liegt in der Zukunft')]
        public bool $reserved,
        #[OA\Property(description: 'Ende der aktiven Sperre; null, wenn nicht gesperrt oder abgelaufen')]
        public ?string $reservedUntil,
        #[OA\Property(description: 'UUID der sperrenden Bestellung; null ohne aktive Sperre', format: 'uuid')]
        public ?string $reservedByOrderId,
        public bool $sold,
        public ?string $soldAt,
        #[OA\Property(description: 'UUID der Bestellung des Verkaufs; keine Personendaten', format: 'uuid')]
        public ?string $orderId,
        public ?string $deletedAt,
    ) {
    }

    public static function fromEntity(Article $article, \DateTimeImmutable $now): self
    {
        $reservingOrder = $article->getActiveReservationOrder($now);

        return new self(
            id: $article->getId()->toRfc4122(),
            productVersion: ReferenceResponse::fromEntity($article->getProductVersion()),
            productModel: ReferenceResponse::fromEntity($article->getProductModel()),
            manufacturer: ReferenceResponse::fromEntity($article->getManufacturer()),
            productType: ReferenceResponse::fromEntity($article->getProductType()),
            color: ReferenceResponse::fromEntity($article->getColor()),
            condition: $article->getCondition()->value,
            price: $article->getPrice(),
            description: $article->getDescription(),
            attributeValues: array_map(
                callback: ProductAttributeValueResponse::fromEntity(...),
                array: $article->attributeValuesByName(),
            ),
            listedAt: $article->getListedAt()->format(\DATE_ATOM),
            updatedAt: $article->getUpdatedAt()->format(\DATE_ATOM),
            revision: $article->getRevision(),
            reserved: $article->isReserved($now),
            reservedUntil: $reservingOrder === null ? null : $article->getReservedUntil()?->format(\DATE_ATOM),
            reservedByOrderId: $reservingOrder?->getId()->toRfc4122(),
            sold: $article->isSold(),
            soldAt: $article->getSoldAt()?->format(\DATE_ATOM),
            orderId: $article->getOrderId()?->toRfc4122(),
            deletedAt: $article->getDeletedAt()?->format(\DATE_ATOM),
        );
    }
}
