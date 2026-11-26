<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use App\Validator\NewPassword;
use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Defaults '' statt null: fehlende Felder landen bei NotBlank und erhalten eine deutsche Feldmeldung.
 */
final readonly class ChangePasswordRequest
{
    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Aktuelles Passwort fehlt'),
            new SecurityAssert\UserPassword(message: 'Aktuelles Passwort ist falsch'),
        ])]
        public string $currentPassword = '',
        #[NewPassword]
        public string $newPassword = '',
    ) {
    }
}
