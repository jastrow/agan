<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use App\Validator\NewPassword;
use Symfony\Component\Validator\Constraints as Assert;

/** Defaults '' instead of null: missing fields end up at NotBlank and get a German field message. */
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
