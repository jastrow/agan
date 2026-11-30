<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Ware;
use OpenApi\Attributes as OA;

// Nullable Felder sind immer enthalten (null möglich); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['lockedUntil', 'lockedBestellungId', 'verkauftAm', 'bestellungId', 'geloeschtAm'])]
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
        #[OA\Property(description: 'Abgeleitet: lockedUntil liegt in der Zukunft')]
        public bool $locked,
        #[OA\Property(description: 'Ende der aktiven Sperre; null, wenn nicht gesperrt oder abgelaufen')]
        public ?string $lockedUntil,
        #[OA\Property(description: 'UUID der sperrenden Bestellung; null ohne aktive Sperre', format: 'uuid')]
        public ?string $lockedBestellungId,
        public bool $verkauft,
        public ?string $verkauftAm,
        #[OA\Property(description: 'UUID der Bestellung des Verkaufs; keine Personendaten', format: 'uuid')]
        public ?string $bestellungId,
        public ?string $geloeschtAm,
    ) {
    }

    public static function fromEntity(Ware $ware, \DateTimeImmutable $jetzt): self
    {
        $sperre = $ware->aktiveSperreVon($jetzt);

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
            eigenschaftswerte: array_map(
                callback: EigenschaftswertResponse::fromEntity(...),
                array: $ware->eigenschaftswerteNachName(),
            ),
            eingestelltAm: $ware->getEingestelltAm()->format(\DATE_ATOM),
            geaendertAm: $ware->getGeaendertAm()->format(\DATE_ATOM),
            revision: $ware->getRevision(),
            locked: $ware->isGesperrt($jetzt),
            lockedUntil: $sperre === null ? null : $ware->getLockedUntil()?->format(\DATE_ATOM),
            lockedBestellungId: $sperre?->getId()->toRfc4122(),
            verkauft: $ware->isVerkauft(),
            verkauftAm: $ware->getVerkauftAm()?->format(\DATE_ATOM),
            bestellungId: $ware->getBestellungId()?->toRfc4122(),
            geloeschtAm: $ware->getGeloeschtAm()?->format(\DATE_ATOM),
        );
    }
}
