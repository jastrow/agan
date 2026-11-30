<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Api\V1\SerializerGruppen;
use Symfony\Component\Serializer\Attribute\Groups;
use App\Entity\Stammdatum;

/**
 * Verweis auf ein Stammdatum (Id und Name) in Antworten anderer Ressourcen.
 */
final readonly class ReferenzResponse
{
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG, SerializerGruppen::WARENKORB])]
        public string $id,
        #[Groups([SerializerGruppen::KATALOG, SerializerGruppen::WARENKORB])]
        public string $name,
    ) {
    }

    public static function fromEntity(Stammdatum $stammdatum): self
    {
        return new self(id: $stammdatum->getId()->toRfc4122(), name: $stammdatum->getName());
    }
}
