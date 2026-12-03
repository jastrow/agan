<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\MasterDataItem;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\SerializedName;

// `geloeschtAm` is always included (null for active entries); nelmio otherwise treats nullable as optional.
#[OA\Schema(required: ['geloeschtAm'])]
final readonly class MasterDataResponse
{
    public function __construct(
        public string $id,
        public string $name,
        #[SerializedName('geloeschtAm')]
        public ?string $deletedAt,
    ) {
    }

    public static function fromEntity(MasterDataItem $masterDataItem): self
    {
        return new self(
            id: $masterDataItem->getId()->toRfc4122(),
            name: $masterDataItem->getName(),
            deletedAt: $masterDataItem->getDeletedAt()?->format(\DATE_ATOM),
        );
    }
}
