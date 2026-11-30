<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Katalog;

use App\Api\V1\Response\Admin\EigenschaftswertResponse;
use App\Api\V1\Response\Admin\ReferenzResponse;
use App\Api\V1\SerializerGruppen;
use App\Entity\Ware;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class KatalogWareResponse
{
    /**
     * @param list<EigenschaftswertResponse> $eigenschaftswerte
     */
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG])]
        public string $id,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $warentyp,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $hersteller,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $modell,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $version,
        #[Groups([SerializerGruppen::KATALOG])]
        public ReferenzResponse $farbe,
        #[Groups([SerializerGruppen::KATALOG])]
        public string $zustand,
        #[Groups([SerializerGruppen::KATALOG])]
        public int $preis,
        #[Groups([SerializerGruppen::KATALOG])]
        public string $beschreibung,
        #[Groups([SerializerGruppen::KATALOG])]
        public string $eingestelltAm,
        #[Groups([SerializerGruppen::KATALOG])]
        public bool $locked,
        #[Groups([SerializerGruppen::KATALOG])]
        public bool $verkauft,
        #[Groups([SerializerGruppen::KATALOG])]
        public array $eigenschaftswerte,
    ) {
    }

    public static function fromEntity(Ware $ware, \DateTimeImmutable $jetzt): self
    {
        return new self(
            id: $ware->getId()->toRfc4122(),
            warentyp: ReferenzResponse::fromEntity($ware->getWarentyp()),
            hersteller: ReferenzResponse::fromEntity($ware->getHersteller()),
            modell: ReferenzResponse::fromEntity($ware->getModell()),
            version: ReferenzResponse::fromEntity($ware->getVersion()),
            farbe: ReferenzResponse::fromEntity($ware->getFarbe()),
            zustand: $ware->getZustand()->value,
            preis: $ware->getPreis(),
            beschreibung: $ware->getBeschreibung(),
            eingestelltAm: $ware->getEingestelltAm()->format(\DATE_ATOM),
            locked: $ware->isGesperrt($jetzt),
            verkauft: $ware->isVerkauft(),
            eigenschaftswerte: array_map(
                callback: EigenschaftswertResponse::fromEntity(...),
                array: $ware->eigenschaftswerteNachName(),
            ),
        );
    }
}
