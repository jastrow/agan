<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Katalog;

use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ModellKatalogQuery
{
    public function __construct(
        #[Assert\Uuid(message: 'Der Hersteller muss eine gültige UUID sein.')]
        public ?string $hersteller = null,
        #[Assert\Uuid(message: 'Der Warentyp muss eine gültige UUID sein.')]
        public ?string $warentyp = null,
    ) {
    }

    public function herstellerId(): ?Uuid
    {
        return $this->hersteller === null || $this->hersteller === '' ? null : Uuid::fromString($this->hersteller);
    }

    public function warentypId(): ?Uuid
    {
        return $this->warentyp === null || $this->warentyp === '' ? null : Uuid::fromString($this->warentyp);
    }
}
