<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Stammdatum;
use OpenApi\Attributes as OA;

// geloeschtAm ist immer enthalten (null bei aktiven Einträgen); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['geloeschtAm'])]
final readonly class StammdatumResponse
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $geloeschtAm,
    ) {
    }

    public static function fromEntity(Stammdatum $stammdatum): self
    {
        return new self(
            id: $stammdatum->getId()->toRfc4122(),
            name: $stammdatum->getName(),
            geloeschtAm: $stammdatum->getGeloeschtAm()?->format(\DATE_ATOM),
        );
    }
}
