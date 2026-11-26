<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bestätigung der Kontolöschung mit dem aktuellen Passwort. Default '' statt null: fehlendes Feld → NotBlank.
 */
final readonly class DeleteAccountRequest
{
    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Aktuelles Passwort fehlt'),
            new SecurityAssert\UserPassword(message: 'Aktuelles Passwort ist falsch'),
        ])]
        public string $currentPassword = '',
    ) {
    }
}
