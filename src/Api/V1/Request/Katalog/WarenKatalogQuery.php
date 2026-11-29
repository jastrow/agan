<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Katalog;

use App\Ware\WarenSortierung;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class WarenKatalogQuery
{
    public function __construct(
        #[Assert\Uuid(message: 'Der Warentyp muss eine gültige UUID sein.')]
        public ?string $warentyp = null,
        #[Assert\Uuid(message: 'Der Hersteller muss eine gültige UUID sein.')]
        public ?string $hersteller = null,
        #[Assert\Uuid(message: 'Das Modell muss eine gültige UUID sein.')]
        public ?string $modell = null,
        #[Assert\Uuid(message: 'Die Version muss eine gültige UUID sein.')]
        public ?string $version = null,
        #[Assert\Choice(callback: [WarenSortierung::class, 'werte'], message: 'Ungültige Sortierung.')]
        #[OA\Property(enum: ['eingestelltAm_desc', 'preis_asc', 'preis_desc'], default: 'eingestelltAm_desc')]
        public string $sort = 'eingestelltAm_desc',
    ) {
    }

    public function warentypId(): ?Uuid
    {
        return self::uuid($this->warentyp);
    }

    public function herstellerId(): ?Uuid
    {
        return self::uuid($this->hersteller);
    }

    public function modellId(): ?Uuid
    {
        return self::uuid($this->modell);
    }

    public function versionId(): ?Uuid
    {
        return self::uuid($this->version);
    }

    public function sortierung(): WarenSortierung
    {
        return WarenSortierung::from($this->sort);
    }

    private static function uuid(?string $wert): ?Uuid
    {
        return $wert === null || $wert === '' ? null : Uuid::fromString($wert);
    }
}
