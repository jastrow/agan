<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Warenkorb;

use App\Api\V1\SerializerGruppen;
use App\Warenkorb\Ansicht\PositionsAnsicht;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

// aktuellerPreis und ware sind immer enthalten (null möglich); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['aktuellerPreis', 'ware'])]
final readonly class WarenkorbpositionResponse
{
    public function __construct(
        #[Groups([SerializerGruppen::WARENKORB])]
        public string $id,
        #[Groups([SerializerGruppen::WARENKORB])]
        public string $wareId,
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(description: 'Preis in Cent beim Hinzufügen')]
        public int $preisSnapshot,
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(description: 'Aktueller Warenpreis in Cent; null, wenn die Ware unbekannt ist')]
        public ?int $aktuellerPreis,
        #[Groups([SerializerGruppen::WARENKORB])]
        public bool $preisAbweichung,
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(description: 'false, wenn die Ware verkauft oder gelöscht ist')]
        public bool $verfuegbar,
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(description: 'true, wenn die Ware aktuell von einer fremden Bestellung gesperrt ist')]
        public bool $gesperrt,
        #[Groups([SerializerGruppen::WARENKORB])]
        #[OA\Property(description: 'true, wenn die Ware aktuell von der eigenen laufenden Bestellung gesperrt ist')]
        public bool $inEigenerBestellung,
        #[Groups([SerializerGruppen::WARENKORB])]
        public string $hinzugefuegtAm,
        #[Groups([SerializerGruppen::WARENKORB])]
        public ?WarenkorbWareResponse $ware,
    ) {
    }

    public static function fromAnsicht(PositionsAnsicht $position): self
    {
        $ware = $position->ware;

        return new self(
            id: ($position->positionId ?? throw new \LogicException('Position ohne Id.'))->toRfc4122(),
            wareId: $position->wareId->toRfc4122(),
            preisSnapshot: $position->preisSnapshot,
            aktuellerPreis: $position->aktuellerPreis,
            preisAbweichung: $position->preisAbweichung,
            verfuegbar: $position->verfuegbar,
            gesperrt: $position->gesperrt,
            inEigenerBestellung: $position->inEigenerBestellung,
            hinzugefuegtAm: $position->hinzugefuegtAm->format(\DATE_ATOM),
            ware: $ware === null ? null : WarenkorbWareResponse::fromEntity($ware),
        );
    }
}
