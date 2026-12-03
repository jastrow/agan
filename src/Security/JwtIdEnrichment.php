<?php

declare(strict_types=1);

namespace App\Security;

use Lexik\Bundle\JWTAuthenticationBundle\Services\PayloadEnrichmentInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Lexik sets `jti` only with the blocklist feature enabled. Without `jti`, RS256 yields identical tokens
 * for two logins in the same second.
 */
#[AutoconfigureTag('lexik_jwt_authentication.payload_enrichment')]
final readonly class JwtIdEnrichment implements PayloadEnrichmentInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function enrich(UserInterface $user, array &$payload): void
    {
        $payload['jti'] = Uuid::v4()->toRfc4122();
    }
}
