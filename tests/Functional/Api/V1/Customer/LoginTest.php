<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Customer;
use App\Entity\RefreshToken;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class LoginTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string REFRESH_URI = '/api/v1/auth/token/refresh';
    private const string LOGOUT_URI = '/api/v1/auth/logout';
    private const string PROFILE_URI = '/api/v1/me';
    private const string EMAIL = 'max.muster@example.com';
    private const string WRONG_PASSWORD = 'Falsches-Passwort-2026!';
    private const int ACCESS_TOKEN_TTL_SECONDS = 900;
    private const int REFRESH_TOKEN_TTL_SECONDS = 2592000;
    private const int CLOCK_TOLERANCE_SECONDS = 60;
    private const int LOGIN_THROTTLE_INTERVAL_SECONDS = 900;

    public function testVerifiedCustomerReceivesAccessAndRefreshToken(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $tokens = $this->loginViaApi($client, '  Max.Muster@EXAMPLE.com ');

        self::assertSame(['token', 'refreshToken'], array_keys($this->decodeJsonResponse($client)));
        self::assertNotSame('', $tokens['token']);
        self::assertNotSame('', $tokens['refreshToken']);
        self::assertNull($client->getCookieJar()->get('MOCKSESSID'));
        self::assertCount(0, $client->getResponse()->headers->getCookies());
        self::assertSame(0, $this->anzahlWarenkoerbe());

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader($tokens['token']));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testWrongPasswordReturns401LoginFailed(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $client->jsonRequest('POST', self::LOGIN_URI, ['email' => self::EMAIL, 'password' => self::WRONG_PASSWORD]);

        $problem = $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
        self::assertSame('Login fehlgeschlagen', $problem['title']);
    }

    public function testUnverifiedReturnsSame401AsWrongPassword(): void
    {
        $client = self::createClient();
        CustomerFactory::createOne(['email' => self::EMAIL]);

        $this->assertLoginRejectedLikeWrongPassword($client, self::EMAIL);
    }

    public function testDeletedReturnsSame401(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->deleted()->create(['email' => self::EMAIL]);

        $this->assertLoginRejectedLikeWrongPassword($client, self::EMAIL);
    }

    public function testUnknownEmailReturnsSame401(): void
    {
        $client = self::createClient();

        $this->assertLoginRejectedLikeWrongPassword($client, 'unbekannt@example.com');
    }

    public function testLoginWithPendingEmailReturnsSame401(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->withPendingEmail('neu@example.com')->create(['email' => self::EMAIL]);

        $this->assertLoginRejectedLikeWrongPassword($client, 'neu@example.com');
    }

    public function testJwtSubjectIsCustomerUuid(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $payload = $this->parseAccessToken($this->loginViaApi($client, self::EMAIL)['token']);

        self::assertSame($customer->getId()->toRfc4122(), $payload['username'] ?? null);
        self::assertNotContains(self::EMAIL, $payload);
    }

    public function testAccessTokenLifetimeIs900Seconds(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $payload = $this->parseAccessToken($this->loginViaApi($client, self::EMAIL)['token']);

        self::assertIsInt($payload['iat'] ?? null);
        self::assertIsInt($payload['exp'] ?? null);
        self::assertSame(self::ACCESS_TOKEN_TTL_SECONDS, $payload['exp'] - $payload['iat']);
    }

    public function testExpiredAccessTokenIsRejected(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        // Lexik prüft `exp` gegen time(); MockClock wirkt dort nicht. Daher korrekt signiertes, abgelaufenes Token.
        $issuedAt = time() - self::ACCESS_TOKEN_TTL_SECONDS - 60;
        $expiredToken = $this->encoder()->encode([
            'username' => $customer->getUserIdentifier(),
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::ACCESS_TOKEN_TTL_SECONDS,
        ]);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader($expiredToken));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testRefreshTokenLifetimeIs30Days(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $loginTime = time();

        $refreshToken = $this->loginViaApi($client, self::EMAIL)['refreshToken'];

        $storedToken = $this->refreshTokenManager()->get($refreshToken);
        self::assertNotNull($storedToken, 'Refresh-Token wurde nicht gespeichert.');
        $validUntil = $storedToken->getValid();
        self::assertNotNull($validUntil);
        self::assertEqualsWithDelta(
            $loginTime + self::REFRESH_TOKEN_TTL_SECONDS,
            $validUntil->getTimestamp(),
            self::CLOCK_TOLERANCE_SECONDS,
        );
    }

    public function testRefreshReturnsNewAccessToken(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $refreshToken = $this->loginViaApi($client, self::EMAIL)['refreshToken'];

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $refreshToken]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertIsString($body['token'] ?? null);
        self::assertIsString($body['refreshToken'] ?? null);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader($body['token']));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testInvalidRefreshTokenReturns401(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => 'unbekanntes-refresh-token']);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
    }

    public function testDeletedCustomerIsRejectedWithValidAccessToken(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $authorization = $this->bearerHeaderFor($customer);
        $this->markDeleted($customer);

        $client->request('GET', self::PROFILE_URI, server: $authorization);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testValidlySignedTokenWithNonUuidIdentifierReturns401(): void
    {
        $client = self::createClient();
        $issuedAt = time();
        $token = $this->encoder()->encode([
            'username' => 'admin',
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::ACCESS_TOKEN_TTL_SECONDS,
        ]);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader($token));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testRefreshTokenOfNonUuidUserIsRejectedAtCustomerRoute(): void
    {
        $client = self::createClient();
        $manager = $this->refreshTokenManager();
        $manager->save(
            new RefreshToken()
                ->setUsername('admin')
                ->setRefreshToken('refresh-token-fuer-admin')
                ->setValid(new \DateTime('+1 day')),
        );

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => 'refresh-token-fuer-admin']);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
    }

    public function testTwoLoginsReturnDifferentAccessTokens(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $first = $this->loginViaApi($client, self::EMAIL)['token'];
        $second = $this->loginViaApi($client, self::EMAIL)['token'];

        self::assertNotSame($first, $second);
    }

    public function testSixthFailedAttemptReturns429WithRetryAfter(): void
    {
        $client = self::createClient();
        // Zähler des Login-Throttlings liegt im Kernel; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $client->jsonRequest('POST', self::LOGIN_URI, ['email' => self::EMAIL, 'password' => self::WRONG_PASSWORD]);
            $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
        }

        $client->jsonRequest('POST', self::LOGIN_URI, ['email' => self::EMAIL, 'password' => self::WRONG_PASSWORD]);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        $this->assertRetryAfterSeconds($client, self::LOGIN_THROTTLE_INTERVAL_SECONDS);
    }

    public function testLogoutReturns204AndRefreshTokenIsRejectedAfterwards(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $tokens = $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest(
            'POST',
            self::LOGOUT_URI,
            ['refreshToken' => $tokens['refreshToken']],
            $this->bearerHeader($tokens['token']),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $tokens['refreshToken']]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
    }

    public function testLogoutWithUnknownOrForeignTokenReturns204(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        CustomerFactory::new()->verified()->create(['email' => 'andere@example.com']);
        $ownTokens = $this->loginViaApi($client, self::EMAIL);
        $foreignRefreshToken = $this->loginViaApi($client, 'andere@example.com')['refreshToken'];

        $client->jsonRequest(
            'POST',
            self::LOGOUT_URI,
            ['refreshToken' => 'unbekanntes-refresh-token'],
            $this->bearerHeader($ownTokens['token']),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $client->jsonRequest(
            'POST',
            self::LOGOUT_URI,
            ['refreshToken' => $foreignRefreshToken],
            $this->bearerHeader($ownTokens['token']),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        // Fremdes Token darf durch den Logout eines anderen Customers nicht entwertet werden.
        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $foreignRefreshToken]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testLogoutRequiresAuthentication(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $refreshToken = $this->loginViaApi($client, self::EMAIL)['refreshToken'];

        $client->jsonRequest('POST', self::LOGOUT_URI, ['refreshToken' => $refreshToken]);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $refreshToken]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testFailedJwtAndRefreshAttemptsDoNotConsumeLoginThrottle(): void
    {
        $client = self::createClient();
        // Zähler des Login-Throttlings liegt im Kernel; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        // Mehr als das globale IP-Limit des Login-Throttlings (5 × max_attempts = 25).
        $failedAttemptsPerAuthenticator = 30;

        for ($attempt = 1; $attempt <= $failedAttemptsPerAuthenticator; ++$attempt) {
            $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader('kein.gueltiges.token'));
            $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
        }

        for ($attempt = 1; $attempt <= $failedAttemptsPerAuthenticator; ++$attempt) {
            $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => 'unbekanntes-refresh-token']);
            $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
        }

        $this->loginViaApi($client, self::EMAIL);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function protectedRouteProvider(): iterable
    {
        yield 'Profil anzeigen' => ['GET', self::PROFILE_URI];
        yield 'Profil ändern' => ['PATCH', self::PROFILE_URI];
        yield 'Konto löschen' => ['DELETE', self::PROFILE_URI];
        yield 'Passwort ändern' => ['PUT', self::PROFILE_URI . '/password'];
        yield 'Logout' => ['POST', self::LOGOUT_URI];
    }

    #[DataProvider('protectedRouteProvider')]
    public function testProtectedRoutesWithoutTokenReturn401Problem(string $method, string $uri): void
    {
        $client = self::createClient();

        $client->jsonRequest($method, $uri);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    #[DataProvider('protectedRouteProvider')]
    public function testProtectedRoutesWithInvalidTokenReturn401Problem(string $method, string $uri): void
    {
        $client = self::createClient();

        $client->jsonRequest($method, $uri, server: $this->bearerHeader('kein.gueltiges.token'));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    private function assertLoginRejectedLikeWrongPassword(KernelBrowser $client, string $email): void
    {
        CustomerFactory::new()->verified()->create(['email' => 'referenz@example.com']);
        $client->jsonRequest('POST', self::LOGIN_URI, [
            'email' => 'referenz@example.com',
            'password' => self::WRONG_PASSWORD,
        ]);
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
        $wrongPasswordResponse = $client->getResponse();

        $client->jsonRequest('POST', self::LOGIN_URI, ['email' => $email, 'password' => CustomerFactory::PASSWORD]);

        $response = $client->getResponse();
        self::assertSame($wrongPasswordResponse->getStatusCode(), $response->getStatusCode());
        self::assertSame($wrongPasswordResponse->getContent(), $response->getContent());
        self::assertSame(
            $wrongPasswordResponse->headers->get('Content-Type'),
            $response->headers->get('Content-Type'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAccessToken(string $accessToken): array
    {
        $tokenManager = self::getContainer()->get(JWTTokenManagerInterface::class);
        self::assertInstanceOf(JWTTokenManagerInterface::class, $tokenManager);

        /** @var array<string, mixed> */
        return $tokenManager->parse($accessToken);
    }

    private function encoder(): JWTEncoderInterface
    {
        $encoder = self::getContainer()->get(JWTEncoderInterface::class);
        self::assertInstanceOf(JWTEncoderInterface::class, $encoder);

        return $encoder;
    }

    private function refreshTokenManager(): RefreshTokenManagerInterface
    {
        $manager = self::getContainer()->get(RefreshTokenManagerInterface::class);
        self::assertInstanceOf(RefreshTokenManagerInterface::class, $manager);

        return $manager;
    }

    private function markDeleted(Customer $customer): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $managedCustomer = $entityManager->find(Customer::class, $customer->getId());
        self::assertInstanceOf(Customer::class, $managedCustomer);
        $managedCustomer->markDeleted(new \DateTimeImmutable('2026-01-01 00:00:00'));
        $entityManager->flush();
    }

    private function anzahlWarenkoerbe(): int
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return (int) $connection->fetchOne('SELECT COUNT(*) FROM warenkorb');
    }
}
