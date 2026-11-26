<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Refresh-Token, das beim Logout entwertet wird. Default '' statt null: fehlendes Feld → NotBlank.
 */
final readonly class LogoutRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Refresh-Token fehlt')]
        public string $refreshToken = '',
    ) {
    }
}
