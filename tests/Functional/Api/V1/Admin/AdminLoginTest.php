<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AdminCredentials;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class AdminLoginTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string ME_URI = '/api/v1/admin/me';
    private const string WRONG_PASSWORD = 'Falsches-Passwort-2026!';
    private const string CUSTOMER_EMAIL = 'max.muster@example.com';
    private const int ACCESS_TOKEN_TTL_SECONDS = 900;
    private const int LOGIN_THROTTLE_INTERVAL_SECONDS = 900;

    public function testValidCredentialsReturnTokenAndRefreshToken(): void
    {
        $client = self::createClient();

        $tokens = $this->loginAdminViaApi($client);

        self::assertSame(['token', 'refreshToken'], array_keys($this->decodeJsonResponse($client)));
        self::assertNotSame('', $tokens['token']);
        self::assertNotSame('', $tokens['refreshToken']);

        $client->request('GET', self::ME_URI, server: $this->bearerHeader($tokens['token']));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testWrongPasswordReturns401LoginFailed(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, [
            'username' => AdminCredentials::USERNAME,
            'password' => self::WRONG_PASSWORD,
        ]);

        $problem = $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
        self::assertSame('Login fehlgeschlagen', $problem['title']);
    }

    public function testUnknownUsernameReturnsIdenticalProblemAsWrongPassword(): void
    {
        $client = self::createClient();
        $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, [
            'username' => AdminCredentials::USERNAME,
            'password' => self::WRONG_PASSWORD,
        ]);
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
        $wrongPasswordResponse = $client->getResponse();

        $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, [
            'username' => 'unbekannt',
            'password' => AdminCredentials::PASSWORD,
        ]);

        $response = $client->getResponse();
        self::assertSame($wrongPasswordResponse->getStatusCode(), $response->getStatusCode());
        self::assertSame($wrongPasswordResponse->getContent(), $response->getContent());
        self::assertSame(
            $wrongPasswordResponse->headers->get('Content-Type'),
            $response->headers->get('Content-Type'),
        );
    }

    public function testEmptyPasswordReturns401(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, [
            'username' => AdminCredentials::USERNAME,
            'password' => '',
        ]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
    }

    public function testCustomerCredentialsAreRejectedAtAdminLogin(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::CUSTOMER_EMAIL]);

        $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, [
            'username' => self::CUSTOMER_EMAIL,
            'password' => CustomerFactory::PASSWORD,
        ]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
    }

    public function testAdminCredentialsAreRejectedAtCustomerLogin(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::LOGIN_URI, [
            'email' => AdminCredentials::USERNAME,
            'password' => AdminCredentials::PASSWORD,
        ]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
    }

    public function testSixthFailedAttemptReturns429WithRetryAfter(): void
    {
        $client = self::createClient();
        // Zähler des Login-Throttlings liegt im Kernel; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        $credentials = ['username' => AdminCredentials::USERNAME, 'password' => self::WRONG_PASSWORD];

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, $credentials);
            $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
        }

        $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, $credentials);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        $this->assertRetryAfterSeconds($client, self::LOGIN_THROTTLE_INTERVAL_SECONDS);
    }

    public function testAdminThrottleDoesNotBlockCustomerLogin(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => self::CUSTOMER_EMAIL]);

        for ($attempt = 1; $attempt <= 6; ++$attempt) {
            $client->jsonRequest('POST', self::ADMIN_LOGIN_URI, [
                'username' => AdminCredentials::USERNAME,
                'password' => self::WRONG_PASSWORD,
            ]);
        }
        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');

        $this->loginViaApi($client, self::CUSTOMER_EMAIL);
    }

    public function testTwoLoginsReturnDifferentTokensBothValid(): void
    {
        $client = self::createClient();

        $first = $this->loginAdminViaApi($client)['token'];
        $second = $this->loginAdminViaApi($client)['token'];

        self::assertNotSame($first, $second);
        foreach ([$first, $second] as $token) {
            $client->request('GET', self::ME_URI, server: $this->bearerHeader($token));
            self::assertResponseStatusCodeSame(Response::HTTP_OK);
        }
    }

    public function testAccessTokenLifetimeIs900Seconds(): void
    {
        $client = self::createClient();
        $token = $this->loginAdminViaApi($client)['token'];

        $tokenManager = self::getContainer()->get(JWTTokenManagerInterface::class);
        self::assertInstanceOf(JWTTokenManagerInterface::class, $tokenManager);
        $payload = $tokenManager->parse($token);

        self::assertSame(AdminCredentials::USERNAME, $payload['username'] ?? null);
        self::assertIsInt($payload['iat'] ?? null);
        self::assertIsInt($payload['exp'] ?? null);
        self::assertSame(self::ACCESS_TOKEN_TTL_SECONDS, $payload['exp'] - $payload['iat']);
    }

    public function testExpiredAdminTokenIsRejected(): void
    {
        $client = self::createClient();
        $encoder = self::getContainer()->get(JWTEncoderInterface::class);
        self::assertInstanceOf(JWTEncoderInterface::class, $encoder);
        // Lexik prüft `exp` gegen time(); daher korrekt signiertes, abgelaufenes Token.
        $issuedAt = time() - self::ACCESS_TOKEN_TTL_SECONDS - 60;
        $expiredToken = $encoder->encode([
            'username' => AdminCredentials::USERNAME,
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::ACCESS_TOKEN_TTL_SECONDS,
        ]);

        $client->request('GET', self::ME_URI, server: $this->bearerHeader($expiredToken));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }
}
