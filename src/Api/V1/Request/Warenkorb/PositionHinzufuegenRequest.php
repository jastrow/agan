<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Warenkorb;

use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ware, die in den Warenkorb gelegt wird. Default '' statt null: fehlendes Feld → NotBlank.
 */
final readonly class PositionHinzufuegenRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Ware fehlt')]
        #[Assert\Uuid(message: 'Ware-ID ist keine gültige UUID')]
        public string $wareId = '',
    ) {
    }

    public function wareId(): Uuid
    {
        return Uuid::fromString($this->wareId);
    }
}
