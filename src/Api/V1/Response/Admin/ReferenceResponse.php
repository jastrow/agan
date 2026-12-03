<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Api\V1\SerializerGroups;
use App\Entity\MasterDataItem;
use Symfony\Component\Serializer\Attribute\Groups;

/** Reference to a master data item (id and name) in responses of other resources. */
final readonly class ReferenceResponse
{
    public function __construct(
        #[Groups([SerializerGroups::CATALOG, SerializerGroups::CART])]
        public string $id,
        #[Groups([SerializerGroups::CATALOG, SerializerGroups::CART])]
        public string $name,
    ) {
    }

    public static function fromEntity(MasterDataItem $masterDataItem): self
    {
        return new self(id: $masterDataItem->getId()->toRfc4122(), name: $masterDataItem->getName());
    }
}
