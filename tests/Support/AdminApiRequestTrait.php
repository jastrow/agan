<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * JSON-Anfragen an die Admin-API mit Admin-Token; benötigt AdminAuthenticatedClientTrait,
 * AuthenticatedClientTrait und ProblemDetailsAssertionsTrait.
 */
trait AdminApiRequestTrait
{
    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function anfrage(KernelBrowser $client, string $methode, string $uri, ?array $payload = null): array
    {
        $server = $this->bearerHeader($this->adminAccessToken());
        if ($payload === null) {
            $client->request($methode, $uri, server: $server);
        } else {
            $client->jsonRequest($methode, $uri, $payload, $server);
        }

        if ((string) $client->getResponse()->getContent() === '') {
            return [];
        }

        return $this->decodeJsonResponse($client);
    }
}
