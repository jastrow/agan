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
     * Entwertet nur ein Token des Eigentümers. Unbekannte oder fremde Tokens bleiben unangetastet,
     * damit die Antwort nicht verrät, ob ein Token existiert.
     */
    public function revokeOwnedBy(string $refreshToken, UserInterface $owner): void
    {
        $stored = $this->refreshTokenManager->get($refreshToken);

        if ($stored !== null && $stored->getUsername() === $owner->getUserIdentifier()) {
            $this->refreshTokenManager->delete($stored);
        }
    }
}
