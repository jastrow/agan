<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Bestellung;

use App\Api\V1\SerializerGruppen;
use App\Entity\Bestellposition;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class BestellpositionResponse
{
    public function __construct(
        #[Groups([SerializerGruppen::BESTELLUNG])]
        public string $wareId,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        #[OA\Property(description: 'Preis-Snapshot in Cent aus dem Warenkorb beim Hinzufügen (Anzeige)')]
        public int $preisSnapshot,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        #[OA\Property(description: 'Verbindlicher Preis in Cent zum Bestellstart')]
        public int $bestellpreis,
        #[Groups([SerializerGruppen::BESTELLUNG])]
        #[OA\Property(
            description: 'true, wenn Snapshot und Bestellpreis verschieden sind '
                . '(im Warenkorb: Snapshot und aktueller Preis)',
        )]
        public bool $preisAbweichung,
    ) {
    }

    public static function fromEntity(Bestellposition $position): self
    {
        return new self(
            wareId: $position->getWare()->getId()->toRfc4122(),
            preisSnapshot: $position->getWarenkorbPreis(),
            bestellpreis: $position->getPreis(),
            preisAbweichung: $position->getWarenkorbPreis() !== $position->getPreis(),
        );
    }
}
