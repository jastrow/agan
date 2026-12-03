<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Catalog;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ProductVersionCatalogQuery
{
    public function __construct(
        #[Assert\Uuid(message: 'Das Modell muss eine gültige UUID sein.')]
        #[SerializedName('modell')]
        public ?string $productModel = null,
    ) {
    }

    public function productModelId(): ?Uuid
    {
        $value = $this->productModel;

        return $value === null || $value === '' ? null : Uuid::fromString($value);
    }
}
