<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Katalog;

use App\Api\V1\Response\Admin\ReferenzResponse;
use App\Api\V1\SerializerGruppen;
use App\Entity\Modell;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class KatalogModellResponse
{
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG])]
        public string $id,
        #[Groups([SerializerGruppen::KATALOG])]
        public string $name,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $hersteller,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $warentyp,
    ) {
    }

    public static function fromEntity(Modell $modell): self
    {
        return new self(
            id: $modell->getId()->toRfc4122(),
            name: $modell->getName(),
            hersteller: ReferenzResponse::fromEntity($modell->getHersteller()),
            warentyp: ReferenzResponse::fromEntity($modell->getWarentyp()),
        );
    }
}
