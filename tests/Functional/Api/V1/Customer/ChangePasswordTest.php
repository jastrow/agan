<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use App\Tests\Support\ResetLinkFromMail;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ChangePasswordTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string URI = '/api/v1/me/password';
    private const string REFRESH_URI = '/api/v1/auth/token/refresh';
    private const string RESET_REQUEST_URI = '/api/v1/auth/password-reset';
    private const string RESET_CONFIRM_URI = '/api/v1/auth/password-reset/confirm';
    private const string EMAIL = 'max.muster@example.com';
    private const string NEW_PASSWORD = 'Neues-Starkes-Kennwort-2027?';
    private const string WRONG_PASSWORD = 'Falsches-Passwort-2026!';

    public function testCorrectCurrentPasswordReturns204AndRevokesRefreshTokens(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $firstSession = $this->loginViaApi($client, self::EMAIL);
        $secondSession = $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest(
            'PUT',
            self::URI,
            ['currentPassword' => CustomerFactory::PASSWORD, 'newPassword' => self::NEW_PASSWORD],
            $this->bearerHeader($firstSession['token']),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());

        foreach ([$firstSession['refreshToken'], $secondSession['refreshToken']] as $refreshToken) {
            $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $refreshToken]);
            $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
        }

        $client->jsonRequest('POST', self::LOGIN_URI, [
            'email' => self::EMAIL,
            'password' => CustomerFactory::PASSWORD,
        ]);
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');

        $this->loginViaApi($client, self::EMAIL, self::NEW_PASSWORD);
    }

    public function testChangingPasswordRemovesOpenResetRequests(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $client->jsonRequest('POST', self::RESET_REQUEST_URI, ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $resetToken = ResetLinkFromMail::token(self::getMailerMessage());
        self::assertSame(1, $this->countResetRequests());
        $session = $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest(
            'PUT',
            self::URI,
            ['currentPassword' => CustomerFactory::PASSWORD, 'newPassword' => self::NEW_PASSWORD],
            $this->bearerHeader($session['token']),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(0, $this->countResetRequests(), 'Offene Reset-Requests müssen entfernt sein.');

        $client->jsonRequest('POST', self::RESET_CONFIRM_URI, [
            'token' => $resetToken,
            'newPassword' => 'Drittes-Starkes-Kennwort-2028#',
        ]);
        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/reset-token-invalid');
        $this->loginViaApi($client, self::EMAIL, self::NEW_PASSWORD);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function missingOrWrongCurrentPasswordProvider(): iterable
    {
        yield 'currentPassword fehlt' => [['newPassword' => self::NEW_PASSWORD]];
        yield 'currentPassword leer' => [['currentPassword' => '', 'newPassword' => self::NEW_PASSWORD]];
        yield 'currentPassword falsch' => [
            ['currentPassword' => self::WRONG_PASSWORD, 'newPassword' => self::NEW_PASSWORD],
        ];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('missingOrWrongCurrentPasswordProvider')]
    public function testMissingOrWrongCurrentPasswordReturns422(array $payload): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $session = $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest('PUT', self::URI, $payload, $this->bearerHeader($session['token']));

        $messagesByField = $this->assertValidationProblemForField($client, 'currentPassword');
        self::assertArrayNotHasKey('newPassword', $messagesByField);
        $this->assertPasswordAndSessionUnchanged($client, $session['refreshToken']);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function invalidNewPasswordProvider(): iterable
    {
        yield 'newPassword fehlt' => [null];
        yield 'newPassword leer' => [''];
        yield 'kürzer als 12 Zeichen' => ['Kurz-2026!x'];
        yield '12 Zeichen, aber zu schwach' => ['aaaaaaaaaaaa'];
        yield 'länger als 4096 Zeichen' => [str_repeat('Ab1!', 1025)];
    }

    #[DataProvider('invalidNewPasswordProvider')]
    public function testWeakOrShortNewPasswordReturns422(?string $newPassword): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $session = $this->loginViaApi($client, self::EMAIL);
        $payload = ['currentPassword' => CustomerFactory::PASSWORD];
        if ($newPassword !== null) {
            $payload['newPassword'] = $newPassword;
        }

        $client->jsonRequest('PUT', self::URI, $payload, $this->bearerHeader($session['token']));

        $messagesByField = $this->assertValidationProblemForField($client, 'newPassword');
        self::assertArrayNotHasKey('currentPassword', $messagesByField);
        $this->assertPasswordAndSessionUnchanged($client, $session['refreshToken']);
    }

    private function assertPasswordAndSessionUnchanged(KernelBrowser $client, string $refreshToken): void
    {
        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $refreshToken]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK, 'Refresh-Token wurde trotz Fehler entwertet.');

        $this->loginViaApi($client, self::EMAIL);
    }

    /**
     * Anzahl gespeicherter Reset-Requests (Tabelle der Entity `ResetPasswordRequest`), je Test isoliert.
     */
    private function countResetRequests(): int
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return (int) $connection->fetchOne('SELECT COUNT(*) FROM reset_password_request');
    }
}
