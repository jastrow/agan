<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Version;
use OpenApi\Attributes as OA;

// geloeschtAm ist immer enthalten (null bei aktiven Einträgen); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['geloeschtAm'])]
final readonly class VersionResponse
{
    public function __construct(
        public string $id,
        public string $name,
        public ReferenzResponse $modell,
        public ?string $geloeschtAm,
    ) {
    }

    public static function fromEntity(Version $version): self
    {
        return new self(
            id: $version->getId()->toRfc4122(),
            name: $version->getName(),
            modell: ReferenzResponse::fromEntity($version->getModell()),
            geloeschtAm: $version->getGeloeschtAm()?->format(\DATE_ATOM),
        );
    }
}
