<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Eigenschaftswert;
use App\Entity\Ware;
use OpenApi\Attributes as OA;

// verkauftAm, kaeufer und geloeschtAm sind immer enthalten (null möglich); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['verkauftAm', 'kaeufer', 'geloeschtAm'])]
final readonly class WareResponse
{
    /**
     * @param list<EigenschaftswertResponse> $eigenschaftswerte
     */
    public function __construct(
        public string $id,
        public ReferenzResponse $version,
        public ReferenzResponse $modell,
        public ReferenzResponse $hersteller,
        public ReferenzResponse $warentyp,
        public ReferenzResponse $farbe,
        public string $zustand,
        public int $preis,
        public string $beschreibung,
        public array $eigenschaftswerte,
        public string $eingestelltAm,
        public string $geaendertAm,
        public int $revision,
        public bool $locked,
        public bool $verkauft,
        public ?string $verkauftAm,
        #[OA\Property(description: 'UUID des Käufers, keine Customer-Daten', format: 'uuid')]
        public ?string $kaeufer,
        public ?string $geloeschtAm,
    ) {
    }

    public static function fromEntity(Ware $ware): self
    {
        $werte = $ware->getEigenschaftswerte()->toArray();
        usort(
            $werte,
            static fn (Eigenschaftswert $a, Eigenschaftswert $b): int => [
                $a->getEigenschaft()->getName(),
                $a->getEigenschaft()->getId()->toRfc4122(),
            ] <=> [$b->getEigenschaft()->getName(), $b->getEigenschaft()->getId()->toRfc4122()],
        );

        return new self(
            id: $ware->getId()->toRfc4122(),
            version: ReferenzResponse::fromEntity($ware->getVersion()),
            modell: ReferenzResponse::fromEntity($ware->getModell()),
            hersteller: ReferenzResponse::fromEntity($ware->getHersteller()),
            warentyp: ReferenzResponse::fromEntity($ware->getWarentyp()),
            farbe: ReferenzResponse::fromEntity($ware->getFarbe()),
            zustand: $ware->getZustand()->value,
            preis: $ware->getPreis(),
            beschreibung: $ware->getBeschreibung(),
            eigenschaftswerte: array_map(EigenschaftswertResponse::fromEntity(...), $werte),
            eingestelltAm: $ware->getEingestelltAm()->format(\DATE_ATOM),
            geaendertAm: $ware->getGeaendertAm()->format(\DATE_ATOM),
            revision: $ware->getRevision(),
            locked: $ware->isLocked(),
            verkauft: $ware->isVerkauft(),
            verkauftAm: $ware->getVerkauftAm()?->format(\DATE_ATOM),
            kaeufer: $ware->getKaeuferId()?->toRfc4122(),
            geloeschtAm: $ware->getGeloeschtAm()?->format(\DATE_ATOM),
        );
    }
}
