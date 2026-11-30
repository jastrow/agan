<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Bestellung;

use App\Api\V1\SerializerGruppen;
use App\Entity\Bestellung;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

// abgeschlossenAm ist immer enthalten (null möglich); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['abgeschlossenAm'])]
final readonly class BestellungResponse
{
    /**
     * @param list<BestellpositionResponse> $positionen
     */
    public function __construct(
        #[Groups([SerializerGruppen::BESTELLUNG])]
        public string $id,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        #[OA\Property(enum: ['in_bestellung', 'bestellt', 'abgebrochen'])]
        public string $status,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        public string $erstelltAm,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        #[OA\Property(description: 'Ende der Sperre und des Bestellvorgangs')]
        public string $lockedUntil,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        #[OA\Property(description: 'Zeitpunkt von Abschluss oder Abbruch; null, solange die Bestellung läuft')]
        public ?string $abgeschlossenAm,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        #[OA\Property(description: 'Summe der Bestellpreise in Cent')]
        public int $summe,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        public array $positionen,
    ) {
    }

    public static function fromEntity(Bestellung $bestellung): self
    {
        return new self(
            id: $bestellung->getId()->toRfc4122(),
            status: $bestellung->getStatus()->value,
            erstelltAm: $bestellung->getErstelltAm()->format(\DATE_ATOM),
            lockedUntil: $bestellung->getLaeuftAbAm()->format(\DATE_ATOM),
            abgeschlossenAm: $bestellung->getAbgeschlossenAm()?->format(\DATE_ATOM),
            summe: $bestellung->getSumme(),
            positionen: array_values(array_map(
                callback: BestellpositionResponse::fromEntity(...),
                array: $bestellung->getPositionen()->toArray(),
            )),
        );
    }
}
