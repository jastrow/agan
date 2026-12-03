<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Catalog;

use App\Article\ArticleSorting;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ArticleCatalogQuery
{
    public function __construct(
        #[Assert\Uuid(message: 'Der Warentyp muss eine gültige UUID sein.')]
        public ?string $productType = null,
        #[Assert\Uuid(message: 'Der Hersteller muss eine gültige UUID sein.')]
        public ?string $manufacturer = null,
        #[Assert\Uuid(message: 'Das Modell muss eine gültige UUID sein.')]
        public ?string $productModel = null,
        #[Assert\Uuid(message: 'Die Version muss eine gültige UUID sein.')]
        public ?string $productVersion = null,
        #[Assert\Choice(callback: [ArticleSorting::class, 'values'], message: 'Ungültige Sortierung.')]
        #[OA\Property(enum: ['listed_at_desc', 'price_asc', 'price_desc'], default: 'listed_at_desc')]
        public string $sort = 'listed_at_desc',
    ) {
    }

    public function productTypeId(): ?Uuid
    {
        return self::uuid($this->productType);
    }

    public function manufacturerId(): ?Uuid
    {
        return self::uuid($this->manufacturer);
    }

    public function productModelId(): ?Uuid
    {
        return self::uuid($this->productModel);
    }

    public function productVersionId(): ?Uuid
    {
        return self::uuid($this->productVersion);
    }

    public function sorting(): ArticleSorting
    {
        return ArticleSorting::from($this->sort);
    }

    private static function uuid(?string $value): ?Uuid
    {
        return $value === null || $value === '' ? null : Uuid::fromString($value);
    }
}
