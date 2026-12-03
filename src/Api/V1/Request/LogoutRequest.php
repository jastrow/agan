<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Refresh token that is revoked on logout. Default '' instead of null: missing field → NotBlank. */
final readonly class LogoutRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Refresh-Token fehlt')]
        public string $refreshToken = '',
    ) {
    }
}
