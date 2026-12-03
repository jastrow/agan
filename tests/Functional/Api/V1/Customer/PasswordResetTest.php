<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use App\Tests\Support\ResetLinkFromMail;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class PasswordResetTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string REQUEST_URI = '/api/v1/auth/password-reset';
    private const string CONFIRM_URI = '/api/v1/auth/password-reset/confirm';
    private const string REFRESH_URI = '/api/v1/auth/token/refresh';
    private const string EMAIL = 'max.muster@example.com';
    private const string NEW_PASSWORD = 'Neues-Starkes-Kennwort-2027?';
    private const string RESET_URL_PREFIX = 'http://localhost/passwort-zuruecksetzen?token=';
    private const int THROTTLE_SECONDS = 300;
    private const int TOKEN_LIFETIME_SECONDS = 3600;

    public function testRequestMailsOnlyVerifiedActiveCustomer(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);

        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertSame('', (string) $client->getResponse()->getContent());
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('Keine Reset-Mail versendet.');
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
    }

    public function testResetMailIsGermanTextOnlyFromConfiguredSender(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);

        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        $configuredSender = $_SERVER['MAILER_SENDER'] ?? null;
        self::assertIsString($configuredSender, 'MAILER_SENDER ist nicht gesetzt.');
        self::assertEmailAddressContains($mail, 'From', Address::create($configuredSender)->getAddress());
        self::assertNull($mail->getHtmlBody(), 'Reset-Mail darf keinen HTML-Teil haben.');
        self::assertEmailTextBodyContains($mail, 'Der Link ist 60 Minuten gültig');
        self::assertSame('Passwort zurücksetzen', $mail->getSubject());
    }

    public function testRequestNormalizesEmailBeforeLookup(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => '  Max.Muster@EXAMPLE.com ']);

        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('Keine Reset-Mail versendet.');
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
    }

    /**
     * @return iterable<string, array{string, callable(): void}>
     */
    public static function requestWithoutMailProvider(): iterable
    {
        yield 'unknown email' => ['unbekannt@example.com', static function (): void {
        }];
        yield 'unverified' => ['unbestaetigt@example.com', static function (): void {
            CustomerFactory::createOne(['email' => 'unbestaetigt@example.com']);
        }];
        yield 'deleted' => ['geloescht@example.com', static function (): void {
            CustomerFactory::new()->verified()->deleted()->create(['email' => 'geloescht@example.com']);
        }];
        yield 'only pending email of another' => ['ausstehend@example.com', static function (): void {
            CustomerFactory::new()
                ->verified()
                ->withPendingEmail('ausstehend@example.com')
                ->create(['email' => 'besitzer@example.com']);
        }];
    }

    /**
     * @param callable(): void $arrange
     */
    #[DataProvider('requestWithoutMailProvider')]
    public function testRequestAnswersIdenticallyWithoutMailForUnknownUnverifiedDeletedOrPendingOnly(
        string $email,
        callable $arrange,
    ): void {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $arrange();

        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertEmailCount(1);
        $successResponse = $client->getResponse();

        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => $email]);

        $response = $client->getResponse();
        self::assertSame($successResponse->getStatusCode(), $response->getStatusCode());
        self::assertSame($successResponse->getContent(), $response->getContent());
        self::assertSame($successResponse->headers->get('Content-Type'), $response->headers->get('Content-Type'));
        self::assertEmailCount(0);
    }

    public function testResetLinkPointsToFrontendWithToken(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);

        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $mail = self::getMailerMessage();
        self::assertStringStartsWith(self::RESET_URL_PREFIX, ResetLinkFromMail::url($mail));
        self::assertNotSame('', ResetLinkFromMail::token($mail));
    }

    public function testSecondRequestWithinThrottleSendsNoMail(): void
    {
        $clock = $this->freezeClock();
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertEmailCount(1);
        $firstResponse = $client->getResponse();

        $clock->sleep(self::THROTTLE_SECONDS - 1);
        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);

        $response = $client->getResponse();
        self::assertSame($firstResponse->getStatusCode(), $response->getStatusCode());
        self::assertSame($firstResponse->getContent(), $response->getContent());
        self::assertEmailCount(0);
    }

    public function testRequestAfterThrottleSendsNewMail(): void
    {
        $clock = $this->freezeClock();
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $firstToken = $this->requestResetToken($client, self::EMAIL);

        $clock->sleep(self::THROTTLE_SECONDS + 1);
        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);

        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertEmailCount(1);
        self::assertNotSame($firstToken, ResetLinkFromMail::token(self::getMailerMessage()));
    }

    public function testFourthRequestWithinHourReturns429(): void
    {
        $client = self::createClient();
        // Rate limiter state lives in the kernel's ArrayAdapter; a reboot would discard it.
        $client->disableReboot();

        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $client->jsonRequest('POST', self::REQUEST_URI, ['email' => 'unbekannt@example.com']);
            self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        }

        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => self::EMAIL]);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function missingEmailProvider(): iterable
    {
        yield 'email missing' => [[]];
        yield 'email empty' => [['email' => '']];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('missingEmailProvider')]
    public function testMissingEmailReturns422(array $payload): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::REQUEST_URI, $payload);

        $this->assertValidationProblemForField($client, 'email');
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, int}>
     */
    public static function publicEndpointProvider(): iterable
    {
        yield 'Request reset' => [self::REQUEST_URI, ['email' => 'unbekannt@example.com'], Response::HTTP_ACCEPTED];
        yield 'Confirm reset' => [
            self::CONFIRM_URI,
            ['token' => str_repeat('a', 40), 'newPassword' => self::NEW_PASSWORD],
            Response::HTTP_BAD_REQUEST,
        ];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('publicEndpointProvider')]
    public function testEndpointsArePublic(string $uri, array $payload, int $expectedStatus): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', $uri, $payload);

        self::assertResponseStatusCodeSame($expectedStatus);
    }

    public function testValidTokenSetsPasswordAndRevokesRefreshTokens(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $firstSession = $this->loginViaApi($client, self::EMAIL);
        $secondSession = $this->loginViaApi($client, self::EMAIL);
        $token = $this->requestResetToken($client, self::EMAIL);

        $client->jsonRequest('POST', self::CONFIRM_URI, ['token' => $token, 'newPassword' => self::NEW_PASSWORD]);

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

    public function testTokenCanBeUsedOnlyOnce(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $token = $this->requestResetToken($client, self::EMAIL);
        $client->jsonRequest('POST', self::CONFIRM_URI, ['token' => $token, 'newPassword' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $client->jsonRequest('POST', self::CONFIRM_URI, [
            'token' => $token,
            'newPassword' => 'Drittes-Starkes-Kennwort-2028#',
        ]);

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/reset-token-invalid');
        $this->loginViaApi($client, self::EMAIL, self::NEW_PASSWORD);
    }

    /**
     * @return iterable<string, array{callable(string): string}>
     */
    public static function invalidTokenProvider(): iterable
    {
        yield 'too short' => [static fn (string $realToken): string => 'abc'];
        yield 'unknown selector' => [static fn (string $realToken): string => str_repeat('x', 40)];
        yield 'Verifier modified' => [
            static fn (string $realToken): string => substr($realToken, 0, -1)
                . ($realToken[-1] === 'a' ? 'b' : 'a'),
        ];
    }

    /**
     * @param callable(string): string $manipulate
     */
    #[DataProvider('invalidTokenProvider')]
    public function testInvalidTokenReturns400(callable $manipulate): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $realToken = $this->requestResetToken($client, self::EMAIL);

        $client->jsonRequest('POST', self::CONFIRM_URI, [
            'token' => $manipulate($realToken),
            'newPassword' => self::NEW_PASSWORD,
        ]);

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/reset-token-invalid');
        $this->loginViaApi($client, self::EMAIL);
    }

    public function testTokenOlderThanOneHourIsRejected(): void
    {
        $clock = $this->freezeClock();
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $token = $this->requestResetToken($client, self::EMAIL);

        $clock->sleep(self::TOKEN_LIFETIME_SECONDS + 1);
        $client->jsonRequest('POST', self::CONFIRM_URI, ['token' => $token, 'newPassword' => self::NEW_PASSWORD]);

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/reset-token-expired');
        $this->loginViaApi($client, self::EMAIL);
    }

    public function testTokenWithinOneHourIsAccepted(): void
    {
        $clock = $this->freezeClock();
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $token = $this->requestResetToken($client, self::EMAIL);

        $clock->sleep(self::TOKEN_LIFETIME_SECONDS - 60);
        $client->jsonRequest('POST', self::CONFIRM_URI, ['token' => $token, 'newPassword' => self::NEW_PASSWORD]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function invalidNewPasswordProvider(): iterable
    {
        yield 'newPassword missing' => [null];
        yield 'newPassword empty' => [''];
        yield 'shorter than 12 characters' => ['Kurz-2026!x'];
        yield '12 characters but too weak' => ['aaaaaaaaaaaa'];
        yield 'longer than 4096 characters' => [str_repeat('Ab1!', 1025)];
    }

    #[DataProvider('invalidNewPasswordProvider')]
    public function testWeakNewPasswordReturns422(?string $newPassword): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $token = $this->requestResetToken($client, self::EMAIL);
        $payload = ['token' => $token];
        if ($newPassword !== null) {
            $payload['newPassword'] = $newPassword;
        }

        $client->jsonRequest('POST', self::CONFIRM_URI, $payload);

        $messagesByField = $this->assertValidationProblemForField($client, 'newPassword');
        self::assertArrayNotHasKey('token', $messagesByField);
        $this->loginViaApi($client, self::EMAIL);

        $client->jsonRequest('POST', self::CONFIRM_URI, ['token' => $token, 'newPassword' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT, 'Token muss nach 422 gültig bleiben.');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function missingTokenProvider(): iterable
    {
        yield 'token missing' => [['newPassword' => self::NEW_PASSWORD]];
        yield 'token empty' => [['token' => '', 'newPassword' => self::NEW_PASSWORD]];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('missingTokenProvider')]
    public function testMissingTokenReturns422(array $payload): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::CONFIRM_URI, $payload);

        $this->assertValidationProblemForField($client, 'token');
    }

    public function testCustomerDeletedAfterRequestCannotReset(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $token = $this->requestResetToken($client, self::EMAIL);
        $this->markDeleted(self::EMAIL);

        $client->jsonRequest('POST', self::CONFIRM_URI, ['token' => $token, 'newPassword' => self::NEW_PASSWORD]);

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/reset-token-invalid');
    }

    /** Requests a reset via the API and returns the token from the mail. */
    private function requestResetToken(KernelBrowser $client, string $email): string
    {
        $client->jsonRequest('POST', self::REQUEST_URI, ['email' => $email]);
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertEmailCount(1);

        return ResetLinkFromMail::token(self::getMailerMessage());
    }

    /** reset-password-bundle reads the time via `Clock::get()`; the frozen clock controls throttle and expiry. */
    private function freezeClock(): MockClock
    {
        $clock = self::mockTime('2026-06-15 10:00:00');
        self::assertInstanceOf(MockClock::class, $clock);

        return $clock;
    }

    private function markDeleted(string $email): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $customer = $entityManager->getRepository(Customer::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(Customer::class, $customer);

        $customer->markDeleted(new \DateTimeImmutable('2026-01-01 00:00:00'));
        $entityManager->flush();
    }
}
