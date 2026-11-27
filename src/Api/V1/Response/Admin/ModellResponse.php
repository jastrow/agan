<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Modell;
use OpenApi\Attributes as OA;

// geloeschtAm ist immer enthalten (null bei aktiven Einträgen); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['geloeschtAm'])]
final readonly class ModellResponse
{
    public function __construct(
        public string $id,
        public string $name,
        public ReferenzResponse $hersteller,
        public ReferenzResponse $warentyp,
        public ?string $geloeschtAm,
    ) {
    }

    public static function fromEntity(Modell $modell): self
    {
        return new self(
            id: $modell->getId()->toRfc4122(),
            name: $modell->getName(),
            hersteller: ReferenzResponse::fromEntity($modell->getHersteller()),
            warentyp: ReferenzResponse::fromEntity($modell->getWarentyp()),
            geloeschtAm: $modell->getGeloeschtAm()?->format(\DATE_ATOM),
        );
    }
}
