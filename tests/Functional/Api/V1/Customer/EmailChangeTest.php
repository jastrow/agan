<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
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

/**
 * E-Mail-Änderung per PATCH /api/v1/me (pendingEmail) und Bestätigung über die gemeinsame Bestätigungsroute.
 */
final class EmailChangeTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PROFILE_URI = '/api/v1/me';
    private const string VERIFY_URI = '/api/v1/customers/verify-email';
    private const string REFRESH_URI = '/api/v1/auth/token/refresh';
    private const string OLD_EMAIL = 'max.muster@example.com';
    private const string NEW_EMAIL = 'neue.adresse@example.com';
    private const string OTHER_NEW_EMAIL = 'zweite.adresse@example.com';
    private const string WRONG_PASSWORD = 'Falsches-Passwort-2026!';
    private const string VERIFICATION_URL_PREFIX = 'http://localhost/registrierung/bestaetigen?';
    private const array LINK_FIELDS = ['id', 'purpose', 'nonce', 'expires', 'token', 'signature'];
    private const int LINK_LIFETIME_SECONDS = 86400;
    private const int CLOCK_TOLERANCE_SECONDS = 60;
    private const int EMAIL_CHANGE_INTERVAL_SECONDS = 3600;

    public function testNewEmailWithPasswordSetsPendingAndMailsOnlyNewAddress(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => '  Neue.Adresse@Example.COM ', 'currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $profile = $this->decodeJsonResponse($client);
        self::assertSame(self::OLD_EMAIL, $profile['email'] ?? null);
        self::assertSame(self::NEW_EMAIL, $profile['pendingEmail'] ?? null);

        $storedRow = $this->storedCustomerRow($customer);
        self::assertSame(self::OLD_EMAIL, $storedRow['email']);
        self::assertSame(self::NEW_EMAIL, $storedRow['pending_email']);

        $this->assertSingleMailOnlyTo(self::NEW_EMAIL);
    }

    public function testLinkPointsToRegistrationConfirmPage(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $requestTime = time();

        $link = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);

        self::assertStringStartsWith(
            self::VERIFICATION_URL_PREFIX,
            VerificationLinkFromMail::url(self::getMailerMessage()),
        );
        self::assertEqualsCanonicalizing(self::LINK_FIELDS, array_keys($link));
        self::assertSame('email_change', $link['purpose']);
        self::assertSame($customer->getId()->toRfc4122(), $link['id']);
        self::assertEqualsWithDelta(
            $requestTime + self::LINK_LIFETIME_SECONDS,
            (int) $link['expires'],
            self::CLOCK_TOLERANCE_SECONDS,
        );
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function missingOrWrongPasswordProvider(): iterable
    {
        yield 'currentPassword fehlt' => [[]];
        yield 'currentPassword leer' => [['currentPassword' => '']];
        yield 'currentPassword falsch' => [['currentPassword' => self::WRONG_PASSWORD]];
    }

    /**
     * @param array<string, string> $passwordPart
     */
    #[DataProvider('missingOrWrongPasswordProvider')]
    public function testMissingOrWrongPasswordReturns422NoMail(array $passwordPart): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => self::NEW_EMAIL, 'firstName' => 'Moritz', ...$passwordPart],
            $this->bearerHeaderFor($customer),
        );

        $messagesByField = $this->assertValidationProblemForField($client, 'currentPassword');
        self::assertArrayNotHasKey('email', $messagesByField);
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{string, callable(): void}>
     */
    public static function takenEmailProvider(): iterable
    {
        yield 'aktiv, bestätigt' => [self::NEW_EMAIL, static function (): void {
            CustomerFactory::new()->verified()->create(['email' => self::NEW_EMAIL]);
        }];
        yield 'aktiv, unbestätigt' => [self::NEW_EMAIL, static function (): void {
            CustomerFactory::createOne(['email' => self::NEW_EMAIL]);
        }];
        yield 'gelöscht' => [self::NEW_EMAIL, static function (): void {
            CustomerFactory::new()->verified()->deleted()->create(['email' => self::NEW_EMAIL]);
        }];
        yield 'aktiv, andere Schreibweise' => ['  Neue.ADRESSE@Example.com ', static function (): void {
            CustomerFactory::new()->verified()->create(['email' => self::NEW_EMAIL]);
        }];
    }

    /**
     * @param callable(): void $arrangeOwner
     */
    #[DataProvider('takenEmailProvider')]
    public function testTakenEmailActiveOrDeletedReturns422NoMail(string $requestedEmail, callable $arrangeOwner): void
    {
        $client = self::createClient();
        $arrangeOwner();
        $customer = $this->createCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => $requestedEmail, 'currentPassword' => CustomerFactory::PASSWORD, 'firstName' => 'Moritz'],
            $this->bearerHeaderFor($customer),
        );

        $messagesByField = $this->assertValidationProblemForField($client, 'email');
        self::assertContains('E-Mail bereits vergeben', $messagesByField['email']);
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertEmailCount(0);
    }

    /**
     * Ohne gültiges Passwort darf die Antwort nicht verraten, ob die Ziel-E-Mail vergeben ist.
     *
     * @param array<string, string> $passwordPart
     */
    #[DataProvider('missingOrWrongPasswordProvider')]
    public function testTakenEmailWithMissingOrWrongPasswordReportsOnlyPasswordError(array $passwordPart): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::NEW_EMAIL]);
        $customer = $this->createCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => self::NEW_EMAIL, 'firstName' => 'Moritz', ...$passwordPart],
            $this->bearerHeaderFor($customer),
        );

        $messagesByField = $this->assertValidationProblemForField($client, 'currentPassword');
        self::assertSame(['currentPassword'], array_keys($messagesByField));
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertEmailCount(0);
    }

    public function testEmailPendingAtOtherCustomerIsAccepted(): void
    {
        $client = self::createClient();
        CustomerFactory::new()
            ->verified()
            ->withPendingEmail(self::NEW_EMAIL)
            ->create(['email' => 'andere@example.com']);
        $customer = $this->createCustomer();

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => self::NEW_EMAIL, 'currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::NEW_EMAIL, $this->storedCustomerRow($customer)['pending_email']);
        $this->assertSingleMailOnlyTo(self::NEW_EMAIL);
    }

    public function testSameEmailDifferentCaseNeedsNoPasswordAndSendsNoMail(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $pendingLink = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => '  MAX.Muster@Example.COM ', 'firstName' => 'Moritz'],
            $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $profile = $this->decodeJsonResponse($client);
        self::assertSame(self::OLD_EMAIL, $profile['email'] ?? null);
        self::assertSame(self::NEW_EMAIL, $profile['pendingEmail'] ?? null);
        self::assertSame('Moritz', $profile['firstName'] ?? null);
        self::assertSame([...$rowBefore, 'first_name' => 'Moritz'], $this->storedCustomerRow($customer));
        self::assertEmailCount(0);

        // Keine echte Änderung → bestehender Bestätigungslink bleibt gültig.
        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($pendingLink));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(self::NEW_EMAIL, $this->storedCustomerRow($customer)['email']);
    }

    public function testRepeatPendingEmailSendsNewMailAndOldLinkReturns400(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $oldLink = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);

        $newLink = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);

        $this->assertSingleMailOnlyTo(self::NEW_EMAIL);
        self::assertNotSame($oldLink['nonce'], $newLink['nonce']);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($oldLink));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-superseded');
        $storedRow = $this->storedCustomerRow($customer);
        self::assertSame(self::OLD_EMAIL, $storedRow['email']);
        self::assertSame(self::NEW_EMAIL, $storedRow['pending_email']);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($newLink));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(self::NEW_EMAIL, $this->storedCustomerRow($customer)['email']);
    }

    public function testOtherEmailReplacesPendingAndOldLinkReturns400(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $oldLink = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);

        $newLink = $this->requestEmailChange($client, $customer, self::OTHER_NEW_EMAIL);

        $this->assertSingleMailOnlyTo(self::OTHER_NEW_EMAIL);
        self::assertSame(self::OTHER_NEW_EMAIL, $this->storedCustomerRow($customer)['pending_email']);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($oldLink));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-superseded');
        $storedRow = $this->storedCustomerRow($customer);
        self::assertSame(self::OLD_EMAIL, $storedRow['email']);
        self::assertSame(self::OTHER_NEW_EMAIL, $storedRow['pending_email']);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($newLink));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(self::OTHER_NEW_EMAIL, $this->storedCustomerRow($customer)['email']);
    }

    public function testFourthChangeWithinHourReturns429WithRetryAfterNoChangeNoMail(): void
    {
        $client = self::createClient();
        // Rate-Limiter-Zustand liegt im ArrayAdapter des Kernels; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        $customer = $this->createCustomer();
        $authorization = $this->bearerHeaderFor($customer);

        foreach (['erste', 'zweite', 'dritte'] as $prefix) {
            $client->jsonRequest(
                'PATCH',
                self::PROFILE_URI,
                ['email' => $prefix . '@example.com', 'currentPassword' => CustomerFactory::PASSWORD],
                $authorization,
            );
            self::assertResponseStatusCodeSame(Response::HTTP_OK);
        }
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => 'vierte@example.com', 'currentPassword' => CustomerFactory::PASSWORD, 'firstName' => 'Moritz'],
            $authorization,
        );

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        $this->assertRetryAfterSeconds($client, self::EMAIL_CHANGE_INTERVAL_SECONDS);
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertSame('dritte@example.com', $rowBefore['pending_email']);
        self::assertEmailCount(0);
    }

    public function testRateLimitCountsOnlyRealEmailChangesPerCustomer(): void
    {
        $client = self::createClient();
        // Rate-Limiter-Zustand liegt im ArrayAdapter des Kernels; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        $customer = $this->createCustomer();
        $otherCustomer = CustomerFactory::new()->verified()->create(['email' => 'andere@example.com']);
        $authorization = $this->bearerHeaderFor($customer);

        foreach (['erste', 'zweite', 'dritte'] as $prefix) {
            $client->jsonRequest(
                'PATCH',
                self::PROFILE_URI,
                ['email' => $prefix . '@example.com', 'currentPassword' => CustomerFactory::PASSWORD],
                $authorization,
            );
            self::assertResponseStatusCodeSame(Response::HTTP_OK);
        }

        $client->jsonRequest('PATCH', self::PROFILE_URI, ['firstName' => 'Moritz'], $authorization);
        self::assertResponseStatusCodeSame(
            Response::HTTP_OK,
            'Profiländerung ohne E-Mail-Änderung ist nicht limitiert.',
        );

        $client->jsonRequest('PATCH', self::PROFILE_URI, ['email' => self::OLD_EMAIL], $authorization);
        self::assertResponseStatusCodeSame(Response::HTTP_OK, 'email = aktuelle E-Mail zählt nicht als Änderung.');

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => self::NEW_EMAIL, 'currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeaderFor($otherCustomer),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_OK, 'Limit gilt je Customer.');
        self::assertSame(self::NEW_EMAIL, $this->storedCustomerRow($otherCustomer)['pending_email']);
    }

    public function testDeletedCustomerCannotChangeEmail(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $authorization = $this->bearerHeaderFor($customer);
        $this->markDeleted($customer);
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => self::NEW_EMAIL, 'currentPassword' => CustomerFactory::PASSWORD],
            $authorization,
        );

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertEmailCount(0);
    }

    public function testLoginWithOldEmailWorksAndPendingEmailFails(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $this->requestEmailChange($client, $customer, self::NEW_EMAIL);

        $this->loginViaApi($client, self::OLD_EMAIL);

        $client->jsonRequest(
            'POST',
            self::LOGIN_URI,
            ['email' => self::NEW_EMAIL, 'password' => CustomerFactory::PASSWORD],
        );
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');
    }

    public function testRefreshTokenStaysValidWhilePending(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $session = $this->loginViaApi($client, self::OLD_EMAIL);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => self::NEW_EMAIL, 'currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeader($session['token']),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader($session['token']));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $session['refreshToken']]);
        self::assertResponseStatusCodeSame(
            Response::HTTP_OK,
            'Refresh-Token wurde durch die E-Mail-Änderung entwertet.',
        );
    }

    public function testConfirmMovesEmailAndLoginWorksWithNewOnly(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $link = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());
        self::assertEmailCount(0);
        $storedRow = $this->storedCustomerRow($customer);
        self::assertSame(self::NEW_EMAIL, $storedRow['email']);
        self::assertNull($storedRow['pending_email']);
        self::assertTrue($storedRow['verified']);

        $this->loginViaApi($client, self::NEW_EMAIL);

        $client->jsonRequest(
            'POST',
            self::LOGIN_URI,
            ['email' => self::OLD_EMAIL, 'password' => CustomerFactory::PASSWORD],
        );
        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/login-failed');

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));
        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-link-superseded');
    }

    public function testExistingRefreshAndAccessTokenStayValidAfterConfirm(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $session = $this->loginViaApi($client, self::OLD_EMAIL);
        $link = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader($session['token']));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::NEW_EMAIL, $this->decodeJsonResponse($client)['email'] ?? null);

        $client->jsonRequest('POST', self::REFRESH_URI, ['refreshToken' => $session['refreshToken']]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $refreshedToken = $this->decodeJsonResponse($client)['token'] ?? null;
        self::assertIsString($refreshedToken);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeader($refreshedToken));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function expiredOrManipulatedLinkProvider(): iterable
    {
        yield 'abgelaufen (älter als 24 h)' => ['expired', '/problems/verification-link-expired'];
        yield 'Signatur manipuliert' => ['signature', '/problems/verification-link-invalid'];
        yield 'Ablauf manipuliert' => ['expires', '/problems/verification-link-invalid'];
    }

    #[DataProvider('expiredOrManipulatedLinkProvider')]
    public function testExpiredOrManipulatedLinkKeepsEmail(string $manipulation, string $expectedType): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $link = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);
        $rowBefore = $this->storedCustomerRow($customer);

        $brokenLink = match ($manipulation) {
            // verify-email-bundle prüft `expires` gegen time(): korrekt signierter Link, Ablauf in der Vergangenheit.
            'expired' => $this->linkForger()->resign($link, ['expires' => (string) (time() - 60)]),
            'signature' => [...$link, 'signature' => strrev($link['signature'])],
            'expires' => [...$link, 'expires' => (string) ((int) $link['expires'] + self::LINK_LIFETIME_SECONDS)],
            default => self::fail('Unbekannte Manipulation: ' . $manipulation),
        };

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($brokenLink));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, $expectedType);
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function meanwhileTakenProvider(): iterable
    {
        yield 'von aktivem Account belegt' => [false];
        yield 'von gelöschtem Account belegt' => [true];
    }

    #[DataProvider('meanwhileTakenProvider')]
    public function testConfirmWhenEmailTakenMeanwhileReturns400AndClearsPending(bool $ownerDeleted): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $link = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);
        $ownerFactory = CustomerFactory::new()->verified();
        $owner = ($ownerDeleted ? $ownerFactory->deleted() : $ownerFactory)->create(['email' => self::NEW_EMAIL]);
        $ownerRowBefore = $this->storedCustomerRow($owner);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/email-already-taken');
        $storedRow = $this->storedCustomerRow($customer);
        self::assertSame(self::OLD_EMAIL, $storedRow['email']);
        self::assertNull($storedRow['pending_email']);
        self::assertSame($ownerRowBefore, $this->storedCustomerRow($owner));
        self::assertEmailCount(0);

        $this->loginViaApi($client, self::OLD_EMAIL);
    }

    public function testConfirmForDeletedAccountReturns400(): void
    {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $link = $this->requestEmailChange($client, $customer, self::NEW_EMAIL);
        $this->markDeleted($customer);
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest('POST', self::VERIFY_URI, $this->onlyLinkFields($link));

        $this->assertProblem($client, Response::HTTP_BAD_REQUEST, '/problems/verification-account-deleted');
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidOtherFieldProvider(): iterable
    {
        yield 'Vorname länger als 255' => ['firstName', str_repeat('a', 256)];
        yield 'Nachname leer' => ['lastName', ''];
        yield 'Anrede unbekannt' => ['salutation', 'herrr'];
        yield 'Geburtstag in der Zukunft' => ['birthday', '2999-01-01'];
    }

    #[DataProvider('invalidOtherFieldProvider')]
    public function testValidationErrorInOtherFieldChangesNothingAndSendsNoMail(
        string $field,
        string $invalidValue,
    ): void {
        $client = self::createClient();
        $customer = $this->createCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => self::NEW_EMAIL, 'currentPassword' => CustomerFactory::PASSWORD, $field => $invalidValue],
            $this->bearerHeaderFor($customer),
        );

        $this->assertValidationProblemForField($client, $field);
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertEmailCount(0);
    }

    private function createCustomer(): Customer
    {
        return CustomerFactory::new()->verified()->create(['email' => self::OLD_EMAIL]);
    }

    /**
     * Echte E-Mail-Änderung über die API; liefert die Query-Parameter des Bestätigungslinks aus der Mail.
     *
     * @return array<string, string>
     */
    private function requestEmailChange(KernelBrowser $client, Customer $customer, string $newEmail): array
    {
        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['email' => $newEmail, 'currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeaderFor($customer),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertEmailCount(1);

        return VerificationLinkFromMail::queryParameters(self::getMailerMessage());
    }

    /**
     * Genau eine Mail im letzten Request, einziger Empfänger (To, Cc, Bcc) ist `$recipient`.
     */
    private function assertSingleMailOnlyTo(string $recipient): void
    {
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);

        $recipients = array_map(
            static fn (Address $address): string => $address->getAddress(),
            [...$mail->getTo(), ...$mail->getCc(), ...$mail->getBcc()],
        );
        self::assertSame([$recipient], $recipients);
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

    /**
     * Gespeicherter Zustand direkt aus der Tabelle, unabhängig vom Identity-Map-Stand des EntityManagers.
     *
     * @return array<string, mixed>
     */
    private function storedCustomerRow(Customer $customer): array
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $row = $connection->fetchAssociative(
            'SELECT * FROM customer WHERE id = ?',
            [$customer->getId()->toRfc4122()],
        );
        self::assertIsArray($row, 'Kein Datensatz für Customer ' . $customer->getId()->toRfc4122());

        return $row;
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

    private function linkForger(): VerificationLinkForger
    {
        return new VerificationLinkForger(self::getContainer()->getParameter('kernel.secret'));
    }
}
