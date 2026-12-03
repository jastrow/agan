<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Catalog;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ProductModelCatalogQuery
{
    public function __construct(
        #[Assert\Uuid(message: 'Der Hersteller muss eine gültige UUID sein.')]
        #[SerializedName('hersteller')]
        public ?string $manufacturer = null,
        #[Assert\Uuid(message: 'Der Warentyp muss eine gültige UUID sein.')]
        #[SerializedName('warentyp')]
        public ?string $productType = null,
    ) {
    }

    public function manufacturerId(): ?Uuid
    {
        $value = $this->manufacturer;

        return $value === null || $value === '' ? null : Uuid::fromString($value);
    }

    public function productTypeId(): ?Uuid
    {
        return $this->productType === null || $this->productType === '' ? null : Uuid::fromString($this->productType);
    }
}
