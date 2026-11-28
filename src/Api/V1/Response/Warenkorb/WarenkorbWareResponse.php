<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Warenkorb;

use App\Api\V1\Response\Admin\ReferenzResponse;
use App\Api\V1\SerializerGruppen;
use App\Entity\Ware;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Kurzinfo zur Ware einer Warenkorbposition.
 */
final readonly class WarenkorbWareResponse
{
    public function __construct(
        #[Groups([SerializerGruppen::WARENKORB])]
        public ReferenzResponse $hersteller,
        #[Groups([SerializerGruppen::WARENKORB])]
        public ReferenzResponse $modell,
        #[Groups([SerializerGruppen::WARENKORB])]
        public ReferenzResponse $version,
        #[Groups([SerializerGruppen::WARENKORB])]
        public ReferenzResponse $farbe,
        #[Groups([SerializerGruppen::WARENKORB])]
        public string $zustand,
    ) {
    }

    public static function fromEntity(Ware $ware): self
    {
        return new self(
            hersteller: ReferenzResponse::fromEntity($ware->getHersteller()),
            modell: ReferenzResponse::fromEntity($ware->getModell()),
            version: ReferenzResponse::fromEntity($ware->getVersion()),
            farbe: ReferenzResponse::fromEntity($ware->getFarbe()),
            zustand: $ware->getZustand()->value,
        );
    }
}
