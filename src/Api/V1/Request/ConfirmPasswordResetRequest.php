<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use App\Validator\NewPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Defaults '' statt null: fehlende Felder landen bei NotBlank und erhalten eine deutsche Feldmeldung.
 */
final readonly class ConfirmPasswordResetRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Token fehlt')]
        public string $token = '',
        #[NewPassword]
        public string $newPassword = '',
    ) {
    }
}
