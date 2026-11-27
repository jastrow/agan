<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Eigenschaft;
use OpenApi\Attributes as OA;

// einheit und geloeschtAm sind immer enthalten (null möglich); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['einheit', 'geloeschtAm'])]
final readonly class EigenschaftResponse
{
    public function __construct(
        public string $id,
        public string $name,
        public ReferenzResponse $warentyp,
        public string $datentyp,
        public ?string $einheit,
        public bool $pflicht,
        public ?string $geloeschtAm,
    ) {
    }

    public static function fromEntity(Eigenschaft $eigenschaft): self
    {
        return new self(
            id: $eigenschaft->getId()->toRfc4122(),
            name: $eigenschaft->getName(),
            warentyp: ReferenzResponse::fromEntity($eigenschaft->getWarentyp()),
            datentyp: $eigenschaft->getDatentyp()->value,
            einheit: $eigenschaft->getEinheit(),
            pflicht: $eigenschaft->isPflicht(),
            geloeschtAm: $eigenschaft->getGeloeschtAm()?->format(\DATE_ATOM),
        );
    }
}
