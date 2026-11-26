<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nur eine E-Mail-Adresse (z. B. Bestätigungsmail erneut senden).
 */
final readonly class EmailRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'E-Mail fehlt', normalizer: 'trim')]
        public string $email = '',
    ) {
    }
}
