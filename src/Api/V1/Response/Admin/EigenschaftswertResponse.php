<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Api\V1\SerializerGruppen;
use Symfony\Component\Serializer\Attribute\Groups;
use App\Entity\Eigenschaftswert;
use OpenApi\Attributes as OA;

// einheit ist immer enthalten (null möglich); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['einheit'])]
final readonly class EigenschaftswertResponse
{
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG])]
        public string $eigenschaftId,
        #[Groups([SerializerGruppen::KATALOG])]
        public string $name,
        #[OA\Property(oneOf: [new OA\Schema(type: 'integer'), new OA\Schema(type: 'string')])]
        #[Groups([SerializerGruppen::KATALOG])]
        public int|string $wert,
        #[Groups([SerializerGruppen::KATALOG])]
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
