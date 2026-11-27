<?php

declare(strict_types=1);

namespace App\Api\V1\Response\Admin;

use App\Entity\Stammdatum;

/**
 * Verweis auf ein Stammdatum (Id und Name) in Antworten anderer Ressourcen.
 */
final readonly class ReferenzResponse
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }

    public static function fromEntity(Stammdatum $stammdatum): self
    {
        return new self($stammdatum->getId()->toRfc4122(), $stammdatum->getName());
    }
}
