<?php

declare(strict_types=1);

namespace App\Security;

use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class RefreshTokenRevoker
{
    public function __construct(private RefreshTokenManagerInterface $refreshTokenManager)
    {
    }

    /**
     * Revokes only a token of the owner. Unknown or foreign tokens stay untouched
     * so that the response does not reveal whether a token exists.
     */
    public function revokeOwnedBy(string $refreshToken, UserInterface $owner): void
    {
        $stored = $this->refreshTokenManager->get($refreshToken);

        if ($stored !== null && $stored->getUsername() === $owner->getUserIdentifier()) {
            $this->refreshTokenManager->delete($stored);
        }
    }
}
