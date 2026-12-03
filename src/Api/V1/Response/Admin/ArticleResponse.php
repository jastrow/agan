<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Article;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\SerializedName;

// Nullable fields are always included (null possible); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['lockedUntil', 'lockedBestellungId', 'verkauftAm', 'bestellungId', 'geloeschtAm'])]
final readonly class ArticleResponse
{
    /**
     * @param list<ProductAttributeValueResponse> $attributeValues
     */
    public function __construct(
        public string $id,
        #[SerializedName('version')]
        public ReferenceResponse $productVersion,
        #[SerializedName('modell')]
        public ReferenceResponse $productModel,
        #[SerializedName('hersteller')]
        public ReferenceResponse $manufacturer,
        #[SerializedName('warentyp')]
        public ReferenceResponse $productType,
        #[SerializedName('farbe')]
        public ReferenceResponse $color,
        #[SerializedName('zustand')]
        public string $condition,
        #[SerializedName('preis')]
        public int $price,
        #[SerializedName('beschreibung')]
        public string $description,
        #[SerializedName('eigenschaftswerte')]
        public array $attributeValues,
        #[SerializedName('eingestelltAm')]
        public string $listedAt,
        #[SerializedName('geaendertAm')]
        public string $updatedAt,
        public int $revision,
        #[OA\Property(description: 'Abgeleitet: lockedUntil liegt in der Zukunft')]
        #[SerializedName('locked')]
        public bool $reserved,
        #[OA\Property(description: 'Ende der aktiven Sperre; null, wenn nicht gesperrt oder abgelaufen')]
        #[SerializedName('lockedUntil')]
        public ?string $reservedUntil,
        #[OA\Property(description: 'UUID der sperrenden Bestellung; null ohne aktive Sperre', format: 'uuid')]
        #[SerializedName('lockedBestellungId')]
        public ?string $reservedByOrderId,
        #[SerializedName('verkauft')]
        public bool $sold,
        #[SerializedName('verkauftAm')]
        public ?string $soldAt,
        #[OA\Property(description: 'UUID der Bestellung des Verkaufs; keine Personendaten', format: 'uuid')]
        #[SerializedName('bestellungId')]
        public ?string $orderId,
        #[SerializedName('geloeschtAm')]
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
