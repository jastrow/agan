<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Katalog;

use App\Api\V1\Response\Admin\ReferenzResponse;
use App\Api\V1\SerializerGruppen;
use App\Entity\Version;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class KatalogVersionResponse
{
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG])]
        public string $id,
        #[Groups([SerializerGruppen::KATALOG])]
        public string $name,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $modell,
    ) {
    }

    public static function fromEntity(Version $version): self
    {
        return new self(
            id: $version->getId()->toRfc4122(),
            name: $version->getName(),
            modell: ReferenzResponse::fromEntity($version->getModell()),
        );
    }
}
