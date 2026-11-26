<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Bearer-Authentifizierung als Admin (stateless, Token direkt über Lexik erzeugt).
 */
trait AdminAuthenticatedClientTrait
{
    private const string ADMIN_LOGIN_URI = '/api/v1/admin/login';

    private function adminAccessToken(): string
    {
        $tokenManager = self::getContainer()->get(JWTTokenManagerInterface::class);
        self::assertInstanceOf(JWTTokenManagerInterface::class, $tokenManager);

        return $tokenManager->create(new InMemoryUser(AdminCredentials::USERNAME, null));
    }

    /**
     * Login über die Admin-API; schlägt fehl, wenn keine Tokens zurückkommen.
     *
     * @return array{token: string, refreshToken: string}
     */
    private function loginAdminViaApi(
        KernelBrowser $client,
        string $username = AdminCredentials::USERNAME,
        string $password = AdminCredentials::PASSWORD,
    ): array {
        $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, ['username' => $username, 'password' => $password]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsString($body['token'] ?? null);
        self::assertIsString($body['refreshToken'] ?? null);

        return ['token' => $body['token'], 'refreshToken' => $body['refreshToken']];
    }
}
