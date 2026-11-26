<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AdminCredentials;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class AdminRefreshLogoutTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string ADMIN_REFRESH_URI = '/api/v1/admin/token/refresh';
    private const string ADMIN_LOGOUT_URI = '/api/v1/admin/logout';
    private const string CUSTOMER_REFRESH_URI = '/api/v1/auth/token/refresh';
    private const string ME_URI = '/api/v1/admin/me';
    private const string CUSTOMER_EMAIL = 'max.muster@example.com';

    public function testRefreshReturnsNewAccessToken(): void
    {
        $client = self::createClient();
        $refreshToken = $this->loginAdminViaApi($client)['refreshToken'];

        $client->jsonRequest('POST', self::ADMIN_REFRESH_URI, ['refreshToken' => $refreshToken]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertIsString($body['token'] ?? null);
        self::assertIsString($body['refreshToken'] ?? null);

        $client->request('GET', self::ME_URI, server: $this->bearerHeader($body['token']));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testInvalidRefreshTokenReturns401(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::ADMIN_REFRESH_URI, ['refreshToken' => 'unbekanntes-refresh-token']);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
    }

    public function testAdminRefreshTokenRejectedAtCustomerRefreshRoute(): void
    {
        $client = self::createClient();
        $refreshToken = $this->loginAdminViaApi($client)['refreshToken'];

        $client->jsonRequest('POST', self::CUSTOMER_REFRESH_URI, ['refreshToken' => $refreshToken]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
    }

    public function testCustomerRefreshTokenRejectedAtAdminRefreshRoute(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::CUSTOMER_EMAIL]);
        $refreshToken = $this->loginViaApi($client, self::CUSTOMER_EMAIL)['refreshToken'];

        $client->jsonRequest('POST', self::ADMIN_REFRESH_URI, ['refreshToken' => $refreshToken]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
    }

    public function testLogoutReturns204AndRefreshTokenRejectedAfterwards(): void
    {
        $client = self::createClient();
        $tokens = $this->loginAdminViaApi($client);
        $otherSession = $this->loginAdminViaApi($client);

        $client->jsonRequest(
            'POST',
            self::ADMIN_LOGOUT_URI,
            ['refreshToken' => $tokens['refreshToken']],
            $this->bearerHeader($tokens['token']),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());

        $client->jsonRequest('POST', self::ADMIN_REFRESH_URI, ['refreshToken' => $tokens['refreshToken']]);
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');

        // Andere Admin-Sitzungen bleiben gültig.
        $client->jsonRequest('POST', self::ADMIN_REFRESH_URI, ['refreshToken' => $otherSession['refreshToken']]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testLogoutWithForeignOrUnknownTokenReturns204AndKeepsForeignToken(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::CUSTOMER_EMAIL]);
        $foreignRefreshToken = $this->loginViaApi($client, self::CUSTOMER_EMAIL)['refreshToken'];
        $adminTokens = $this->loginAdminViaApi($client);

        foreach (['unbekanntes-refresh-token', $foreignRefreshToken] as $refreshToken) {
            $client->jsonRequest(
                'POST',
                self::ADMIN_LOGOUT_URI,
                ['refreshToken' => $refreshToken],
                $this->bearerHeader($adminTokens['token']),
            );
            self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        }

        $client->jsonRequest('POST', self::CUSTOMER_REFRESH_URI, ['refreshToken' => $foreignRefreshToken]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testLogoutRequiresAuthentication(): void
    {
        $client = self::createClient();
        $refreshToken = $this->loginAdminViaApi($client)['refreshToken'];

        $client->jsonRequest('POST', self::ADMIN_LOGOUT_URI, ['refreshToken' => $refreshToken]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');

        $client->jsonRequest('POST', self::ADMIN_REFRESH_URI, ['refreshToken' => $refreshToken]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testLogoutWithoutRefreshTokenReturns422(): void
    {
        $client = self::createClient();
        $token = $this->loginAdminViaApi($client)['token'];

        $client->jsonRequest('POST', self::ADMIN_LOGOUT_URI, [], $this->bearerHeader($token));

        $this->assertValidationProblemForField($client, 'refreshToken');
    }

    public function testFailedRefreshDoesNotConsumeAdminLoginThrottle(): void
    {
        $client = self::createClient();
        // Zähler des Login-Throttlings liegt im Kernel; ein Reboot würde ihn verwerfen.
        $client->disableReboot();

        // Mehr als das globale IP-Limit des Login-Throttlings (5 × max_attempts = 25).
        for ($attempt = 1; $attempt <= 30; ++$attempt) {
            $client->jsonRequest('POST', self::ADMIN_REFRESH_URI, ['refreshToken' => 'unbekanntes-refresh-token']);
            $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
        }

        $this->loginAdminViaApi($client, AdminCredentials::USERNAME, AdminCredentials::PASSWORD);
    }
}
