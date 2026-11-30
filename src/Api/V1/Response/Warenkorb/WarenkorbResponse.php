<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Warenkorb;

use App\Api\V1\SerializerGruppen;
use App\Warenkorb\Ansicht\EigenerWarenkorb;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class WarenkorbResponse
{
    /**
     * @param list<WarenkorbpositionResponse> $positionen
     */
    public function __construct(
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(format: 'uuid')]
        public string $id,
        #[Groups([SerializerGruppen::WARENKORB])]
        public array $positionen,
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(description: 'Summe der Snapshot-Preise verfügbarer Positionen in Cent')]
        public int $summe,
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(description: 'Anzahl aller Positionen')]
        public int $anzahl,
    ) {
    }

    public static function fromEigenem(EigenerWarenkorb $warenkorb): self
    {
        $ansicht = $warenkorb->ansicht;

        return new self(
            id: $warenkorb->id->toRfc4122(),
            positionen: array_map(callback: WarenkorbpositionResponse::fromAnsicht(...), array: $ansicht->positionen),
            summe: $ansicht->summe,
            anzahl: $ansicht->anzahl,
        );
    }
}
