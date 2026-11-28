<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use App\Tests\Support\ResetLinkFromMail;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

final class DeleteAccountTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string URI = '/api/v1/me';
    private const string REFRESH_URI = '/api/v1/auth/token/refresh';
    private const string RESET_REQUEST_URI = '/api/v1/auth/password-reset';
    private const string RESET_CONFIRM_URI = '/api/v1/auth/password-reset/confirm';
    private const string EMAIL = 'max.muster@example.com';
    private const string WRONG_PASSWORD = 'Falsches-Passwort-2026!';

    public function testCorrectPasswordSoftDeletesAndRevokesTokensAndBlocksLogin(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $firstSession = $this->loginViaApi($client, self::EMAIL);
        $secondSession = $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest(
            'DELETE',
            self::URI,
            ['currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeader($firstSession['token']),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());

        $storedRow = $this->storedCustomerRow();
        self::assertSame($customer->getId()->toRfc4122(), $storedRow['id']);
        self::assertSame(self::EMAIL, $storedRow['email'], 'E-Mail muss beim Soft Delete erhalten bleiben.');
        self::assertSame('2026-06-15 10:00:00', $storedRow['deleted_at']);

        $client->jsonRequest('POST', self::LOGIN_URI, [
            'email' => self::EMAIL,
            'password' => CustomerFactory::PASSWORD,
        ]);
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');

        foreach ([$firstSession['refreshToken'], $secondSession['refreshToken']] as $refreshToken) {
            $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $refreshToken]);
            $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/refresh-token-invalid');
        }

        $client->request('GET', self::URI, server: $this->bearerHeader($firstSession['token']));
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testDeletingAccountEmptiesCart(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();
        $session = $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest(
            'DELETE',
            self::URI,
            ['currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeader($session['token']),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM warenkorbposition'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM warenkorb'));
    }

    public function testDeletingAccountRemovesOpenResetRequests(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $client->jsonRequest('POST', self::RESET_REQUEST_URI, ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $resetToken = ResetLinkFromMail::token(self::getMailerMessage());
        self::assertSame(1, $this->countResetRequests());
        $session = $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest(
            'DELETE',
            self::URI,
            ['currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeader($session['token']),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(0, $this->countResetRequests(), 'Offene Reset-Requests müssen entfernt sein.');

        $client->jsonRequest('POST', self::RESET_CONFIRM_URI, [
            'token' => $resetToken,
            'newPassword' => 'Neues-Starkes-Kennwort-2027?',
        ]);
        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/reset-token-invalid');
    }

    /**
     * Rohinhalt des Request-Bodys (Content-Type immer application/json).
     *
     * @return iterable<string, array{string}>
     */
    public static function missingOrWrongPasswordProvider(): iterable
    {
        yield 'Body komplett leer' => [''];
        yield 'leeres JSON-Objekt' => ['{}'];
        yield 'currentPassword leer' => ['{"currentPassword":""}'];
        yield 'currentPassword falsch' => ['{"currentPassword":"' . self::WRONG_PASSWORD . '"}'];
    }

    #[DataProvider('missingOrWrongPasswordProvider')]
    public function testMissingOrWrongPasswordReturns422AndKeepsAccount(string $requestBody): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $session = $this->loginViaApi($client, self::EMAIL);

        $client->request(
            'DELETE',
            self::URI,
            server: [...$this->bearerHeader($session['token']), 'CONTENT_TYPE' => 'application/json'],
            content: $requestBody,
        );

        $this->assertValidationProblemForField($client, 'currentPassword');
        self::assertNull($this->storedCustomerRow()['deleted_at'], 'Konto wurde trotz Fehler gelöscht.');
        $this->assertSessionStillUsable($client, $session);
    }

    /**
     * @param array{token: string, refreshToken: string} $session
     */
    private function assertSessionStillUsable(KernelBrowser $client, array $session): void
    {
        $client->request('GET', self::URI, server: $this->bearerHeader($session['token']));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $session['refreshToken']]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK, 'Refresh-Token wurde trotz Fehler entwertet.');

        $this->loginViaApi($client, self::EMAIL);
    }

    /**
     * Gespeicherter Zustand direkt aus der Tabelle, unabhängig vom Identity-Map-Stand des EntityManagers.
     *
     * @return array<string, mixed>
     */
    private function storedCustomerRow(): array
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $rows = $connection->fetchAllAssociative('SELECT * FROM customer WHERE email = ?', [self::EMAIL]);
        self::assertCount(1, $rows, 'Genau ein Datensatz mit E-Mail ' . self::EMAIL . ' erwartet.');

        return $rows[0];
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
