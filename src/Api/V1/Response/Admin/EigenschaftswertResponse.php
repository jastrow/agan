<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Eigenschaftswert;
use OpenApi\Attributes as OA;

// einheit ist immer enthalten (null möglich); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['einheit'])]
final readonly class EigenschaftswertResponse
{
    public function __construct(
        public string $eigenschaftId,
        public string $name,
        #[OA\Property(oneOf: [new OA\Schema(type: 'integer'), new OA\Schema(type: 'string')])]
        public int|string $wert,
        public ?string $einheit,
    ) {
    }

    public static function fromEntity(Eigenschaftswert $wert): self
    {
        $eigenschaft = $wert->getEigenschaft();

        return new self(
            eigenschaftId: $eigenschaft->getId()->toRfc4122(),
            name: $eigenschaft->getName(),
            wert: $wert->getWert(),
            einheit: $eigenschaft->getEinheit(),
        );
    }
}
