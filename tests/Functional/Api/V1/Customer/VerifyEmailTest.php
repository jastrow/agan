<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\VerificationLinkForger;
use App\Tests\Support\VerificationLinkFromMail;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;

final class VerifyEmailTest extends WebTestCase
{
    private const string VERIFY_URI = '/api/v1/customers/verify-email';
    private const string RESEND_URI = '/api/v1/customers/verify-email/resend';
    private const string REGISTER_URI = '/api/v1/customers';
    private const string EMAIL = 'max.muster@example.com';
    private const string VERIFICATION_URL_PREFIX = 'http://localhost/registrierung/bestaetigen?';
    private const array LINK_FIELDS = ['id', 'purpose', 'nonce', 'expires', 'token', 'signature'];
    private const int LINK_LIFETIME_SECONDS = 86400;
    private const int CLOCK_TOLERANCE_SECONDS = 5;

    public function testValidLinkReturns204AndVerifiesAccount(): void
    {
        $client = self::createClient();
        $link = $this->registerAndReadLink($client);
        self::assertEqualsCanonicalizing(self::LINK_FIELDS, array_keys($link));
        self::assertSame('registration', $link['purpose']);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());
        self::assertTrue($this->isVerified(self::EMAIL));
    }

    public function testRegistrationLinkIsValidFor24Hours(): void
    {
        $client = self::createClient();
        $requestTime = time();

        $link = $this->registerAndReadLink($client);

        self::assertEqualsWithDelta(
            $requestTime + self::LINK_LIFETIME_SECONDS,
            (int) $link['expires'],
            self::CLOCK_TOLERANCE_SECONDS,
        );
    }

    public function testVerificationMailIsGermanTextOnlyFromConfiguredSender(): void
    {
        $client = self::createClient();

        $this->registerAndReadLink($client);

        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        $configuredSender = $_SERVER['MAILER_SENDER'] ?? null;
        self::assertIsString($configuredSender, 'MAILER_SENDER ist nicht gesetzt.');
        self::assertEmailAddressContains($mail, 'From', Address::create($configuredSender)->getAddress());
        self::assertNull($mail->getHtmlBody(), 'Bestätigungsmail darf keinen HTML-Teil haben.');
        self::assertEmailTextBodyContains($mail, 'Der Link ist 24 Stunden gültig.');
        self::assertSame('Bitte bestätige deine E-Mail-Adresse', $mail->getSubject());
    }

    /**
     * @return iterable<string, array{string, callable(array<string, string>): string}>
     */
    public static function manipulatedLinkProvider(): iterable
    {
        yield 'Signatur verändert' => ['signature', static fn (array $link): string => strrev($link['signature'])];
        yield 'Token verändert' => ['token', static fn (array $link): string => base64_encode(random_bytes(32))];
        yield 'Ablauf verlängert' => [
            'expires',
            static fn (array $link): string => (string) ((int) $link['expires'] + 86400),
        ];
        yield 'Nonce verändert' => ['nonce', static fn (array $link): string => bin2hex(random_bytes(16))];
        yield 'unbekannte ID' => ['id', static fn (array $link): string => Uuid::v7()->toRfc4122()];
    }

    /**
     * @param callable(array<string, string>): string $manipulate
     */
    #[DataProvider('manipulatedLinkProvider')]
    public function testManipulatedLinkReturns400ProblemAndKeepsUnverified(string $field, callable $manipulate): void
    {
        $client = self::createClient();
        $link = $this->registerAndReadLink($client);
        $link[$field] = $manipulate($link);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-invalid');
        self::assertFalse($this->isVerified(self::EMAIL));
    }

    public function testExpiredLinkReturns400(): void
    {
        $client = self::createClient();
        $link = $this->registerAndReadLink($client);
        // verify-email-bundle vergleicht `expires` mit time(); korrekt signierter Link mit Ablauf in der Vergangenheit.
        $expiredLink = $this->linkForger()->resign($link, ['expires' => (string) (time() - 60)]);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($expiredLink));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-expired');
        self::assertFalse($this->isVerified(self::EMAIL));
    }

    public function testSignedLinkForOtherAddressReturns400Superseded(): void
    {
        $client = self::createClient();
        $link = $this->registerAndReadLink($client);
        $linkForOtherAddress = $this->linkForger()->resign($link, [
            'token' => $this->linkForger()->tokenFor($link['id'], 'andere-adresse@example.com'),
        ]);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($linkForOtherAddress));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-superseded');
        self::assertFalse($this->isVerified(self::EMAIL));
    }

    public function testLinkCanBeUsedOnlyOnce(): void
    {
        $client = self::createClient();
        $link = $this->registerAndReadLink($client);
        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-superseded');
        self::assertTrue($this->isVerified(self::EMAIL));
    }

    public function testDeletedAccountReturns400(): void
    {
        $client = self::createClient();
        $link = $this->registerAndReadLink($client);
        $this->markDeleted(self::EMAIL);
        $rowBefore = $this->storedCustomerRow(self::EMAIL);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-account-deleted');
        self::assertSame($rowBefore, $this->storedCustomerRow(self::EMAIL));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, int}>
     */
    public static function publicEndpointProvider(): iterable
    {
        yield 'Bestätigung' => [
            self::VERIFY_URI,
            [
                'id' => '0195a1c2-0000-7000-8000-000000000000',
                'purpose' => 'registration',
                'nonce' => str_repeat('a', 32),
                'expires' => '4102444800',
                'token' => 'dG9rZW4=',
                'signature' => 'ungueltig',
            ],
            Response::HTTP_BAD_REQUEST,
        ];
        yield 'erneut senden' => [self::RESEND_URI, ['email' => 'unbekannt@example.com'], Response::HTTP_ACCEPTED];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('publicEndpointProvider')]
    public function testEndpointIsPublic(string $uri, array $payload, int $expectedStatus): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', $uri, $payload);

        self::assertResponseStatusCodeSame($expectedStatus);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function invalidVerifyPayloadProvider(): iterable
    {
        $validLooking = [
            'id' => '0195a1c2-0000-7000-8000-000000000000',
            'purpose' => 'registration',
            'nonce' => str_repeat('a', 32),
            'expires' => '4102444800',
            'token' => 'dG9rZW4=',
            'signature' => 'c2lnbmF0dXJl',
        ];

        foreach (self::LINK_FIELDS as $field) {
            $payload = $validLooking;
            unset($payload[$field]);

            yield $field . ' fehlt' => [$field, $payload];
            yield $field . ' leer' => [$field, [...$validLooking, $field => '']];
        }

        yield 'id keine UUID' => ['id', [...$validLooking, 'id' => 'keine-uuid']];
        yield 'purpose unbekannt' => ['purpose', [...$validLooking, 'purpose' => 'unbekannt']];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('invalidVerifyPayloadProvider')]
    public function testMissingFieldsReturn422(string $expectedField, array $payload): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::VERIFY_URI, $payload);

        $this->assertValidationProblem($client, $expectedField);
    }

    public function testResendSendsNewMailForUnverified(): void
    {
        $client = self::createClient();
        CustomerFactory::createOne(['email' => self::EMAIL]);

        $client->jsonRequest('POST', self::RESEND_URI, ['email' => self::EMAIL]);

        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('Keine Bestätigungsmail versendet.');
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
        self::assertStringStartsWith(self::VERIFICATION_URL_PREFIX, VerificationLinkFromMail::url($mail));

        $newLink = VerificationLinkFromMail::queryParameters($mail);
        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($newLink));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertTrue($this->isVerified(self::EMAIL));
    }

    /**
     * @return iterable<string, array{string, callable(): void}>
     */
    public static function resendWithoutMailProvider(): iterable
    {
        yield 'unbekannte E-Mail' => ['unbekannt@example.com', static function (): void {
        }];
        yield 'bestätigt' => ['bestaetigt@example.com', static function (): void {
            CustomerFactory::new()->verified()->create(['email' => 'bestaetigt@example.com']);
        }];
        yield 'gelöscht' => ['geloescht@example.com', static function (): void {
            CustomerFactory::new()->deleted()->create(['email' => 'geloescht@example.com']);
        }];
        yield 'nur ausstehende E-Mail eines anderen' => ['ausstehend@example.com', static function (): void {
            CustomerFactory::new()
                ->withPendingEmail('ausstehend@example.com')
                ->create(['email' => 'besitzer@example.com']);
        }];
    }

    /**
     * @param callable(): void $arrange
     */
    #[DataProvider('resendWithoutMailProvider')]
    public function testResendAnswersIdenticallyWithoutMailForUnknownVerifiedOrDeleted(
        string $email,
        callable $arrange,
    ): void {
        $client = self::createClient();
        CustomerFactory::createOne(['email' => 'unbestaetigt@example.com']);
        $arrange();

        $client->jsonRequest('POST', self::RESEND_URI, ['email' => 'unbestaetigt@example.com']);
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertEmailCount(1);
        $successResponse = $client->getResponse();

        $client->jsonRequest('POST', self::RESEND_URI, ['email' => $email]);

        $response = $client->getResponse();
        self::assertSame($successResponse->getStatusCode(), $response->getStatusCode());
        self::assertSame($successResponse->getContent(), $response->getContent());
        self::assertSame($successResponse->headers->get('Content-Type'), $response->headers->get('Content-Type'));
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidResendPayloadProvider(): iterable
    {
        yield 'email fehlt' => [[]];
        yield 'email leer' => [['email' => '']];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('invalidResendPayloadProvider')]
    public function testResendWithoutEmailReturns422(array $payload): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::RESEND_URI, $payload);

        $this->assertValidationProblem($client, 'email');
        self::assertEmailCount(0);
    }

    public function testFourthResendReturns429(): void
    {
        $client = self::createClient();
        // Rate-Limiter-Zustand liegt im ArrayAdapter des Kernels; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        CustomerFactory::createOne(['email' => self::EMAIL]);

        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $client->jsonRequest('POST', self::RESEND_URI, ['email' => self::EMAIL]);
            self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        }

        $client->jsonRequest('POST', self::RESEND_URI, ['email' => self::EMAIL]);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        self::assertEmailCount(0);
    }

    public function testOldLinkInvalidAfterResend(): void
    {
        $client = self::createClient();
        $oldLink = $this->registerAndReadLink($client);

        $client->jsonRequest('POST', self::RESEND_URI, ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $newLink = VerificationLinkFromMail::queryParameters(self::getMailerMessage());

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($oldLink));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-superseded');
        self::assertFalse($this->isVerified(self::EMAIL));

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($newLink));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertTrue($this->isVerified(self::EMAIL));
    }

    /**
     * Registriert über die API und liefert die Query-Parameter des Bestätigungslinks aus der Mail.
     *
     * @return array<string, string>
     */
    private function registerAndReadLink(KernelBrowser $client): array
    {
        $client->jsonRequest('POST', self::REGISTER_URI, [
            'email' => self::EMAIL,
            'password' => CustomerFactory::PASSWORD,
            'salutation' => 'herr',
            'firstName' => 'Max',
            'lastName' => 'Muster',
            'birthday' => '1990-05-17',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertEmailCount(1);

        return VerificationLinkFromMail::queryParameters(self::getMailerMessage());
    }

    /**
     * Request-Body in fester Feldreihenfolge, alle Werte als String wie im Link.
     *
     * @param array<string, string> $link
     *
     * @return array<string, string>
     */
    private function onlyLinkFields(array $link): array
    {
        $fields = [];
        foreach (self::LINK_FIELDS as $field) {
            self::assertArrayHasKey($field, $link, 'Link-Parameter fehlt: ' . $field);
            $fields[$field] = $link[$field];
        }

        return $fields;
    }

    private function assertProblem(KernelBrowser $client, int $expectedStatus, string $expectedType): void
    {
        self::assertResponseStatusCodeSame($expectedStatus);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $problem = $this->decodeJson($client);
        self::assertSame($expectedType, $problem['type'] ?? null);
        self::assertIsString($problem['title'] ?? null);
        self::assertSame($expectedStatus, $problem['status'] ?? null);
    }

    private function assertValidationProblem(KernelBrowser $client, string $expectedField): void
    {
        $this->assertProblem($client, Response::HTTP_UNPROCESSABLE_ENTITY, '/problems/validation-failed');
        $problem = $this->decodeJson($client);
        self::assertIsArray($problem['violations'] ?? null);

        $fields = [];
        foreach ($problem['violations'] as $violation) {
            self::assertIsArray($violation);
            self::assertIsString($violation['field'] ?? null);
            self::assertIsString($violation['message'] ?? null);
            $fields[] = $violation['field'];
        }

        self::assertContains($expectedField, $fields, 'Feldfehler fehlt in violations: ' . $expectedField);
    }

    /**
     * Gespeicherter Zustand direkt aus der Tabelle, unabhängig vom Identity-Map-Stand des EntityManagers.
     */
    private function isVerified(string $email): bool
    {
        $verified = $this->storedCustomerRow($email)['verified'];
        self::assertIsBool($verified);

        return $verified;
    }

    /**
     * @return array<string, mixed>
     */
    private function storedCustomerRow(string $email): array
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $row = $connection->fetchAssociative('SELECT * FROM customer WHERE email = ?', [$email]);
        self::assertIsArray($row, 'Kein Datensatz mit E-Mail ' . $email);

        return $row;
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

    private function linkForger(): VerificationLinkForger
    {
        return new VerificationLinkForger(self::getContainer()->getParameter('kernel.secret'));
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(KernelBrowser $client): array
    {
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
