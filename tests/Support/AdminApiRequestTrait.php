<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * JSON requests to the admin API with an admin token; requires AdminAuthenticatedClientTrait,
 * AuthenticatedClientTrait and ProblemDetailsAssertionsTrait.
 */
trait AdminApiRequestTrait
{
    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function adminApiRequest(KernelBrowser $client, string $method, string $uri, ?array $payload = null): array
    {
        $server = $this->bearerHeader($this->adminAccessToken());
        if ($payload === null) {
            $client->request($method, $uri, server: $server);
        } else {
            $client->jsonRequest($method, $uri, $payload, $server);
        }

        if ((string) $client->getResponse()->getContent() === '') {
            return [];
        }

        return $this->decodeJsonResponse($client);
    }
}
