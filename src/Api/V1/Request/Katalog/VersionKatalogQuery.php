<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Katalog;

use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class VersionKatalogQuery
{
    public function __construct(
        #[Assert\Uuid(message: 'Das Modell muss eine gültige UUID sein.')]
        public ?string $modell = null,
    ) {
    }

    public function modellId(): ?Uuid
    {
        return $this->modell === null || $this->modell === '' ? null : Uuid::fromString($this->modell);
    }
}
