<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use App\Tests\Support\VerificationLinkFromMail;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Uid\Uuid;

final class RegisterCustomerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string URI = '/api/v1/customers';
    private const string EMAIL = 'max.muster@example.com';
    private const string PASSWORD = 'Sicheres-Passwort-2026!';
    private const string OTHER_PASSWORD = 'Anderes-Starkes-Kennwort-2027?';
    private const int RATE_LIMIT_INTERVAL_SECONDS = 3600;

    public function testRegistrationWithValidDataCreatesUnverifiedCustomerAndSendsVerificationMail(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload());

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $profile = $this->decodeJson($client);
        self::assertArrayNotHasKey('password', $profile);
        self::assertIsString($profile['id'] ?? null);
        self::assertTrue(Uuid::isValid($profile['id']));
        unset($profile['id']);
        self::assertSame(
            [
                'email' => self::EMAIL,
                'pendingEmail' => null,
                'salutation' => 'herr',
                'firstName' => 'Max',
                'lastName' => 'Muster',
                'birthday' => '1990-05-17',
            ],
            $this->sortedByKeys($profile, ['email', 'pendingEmail', 'salutation', 'firstName', 'lastName', 'birthday']),
        );

        CustomerFactory::repository()->assert()->count(1);
        $customer = $this->findCustomer(self::EMAIL);
        self::assertFalse($customer->isVerified());
        self::assertFalse($customer->isDeleted());

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
        self::assertStringStartsWith(
            'http://localhost/registrierung/bestaetigen?',
            VerificationLinkFromMail::url($mail),
        );
    }

    public function testEmailIsStoredLowercase(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload(['email' => '  Max.Muster@Example.COM ']));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame(self::EMAIL, $this->decodeJson($client)['email']);
        self::assertSame(
            [self::EMAIL],
            $this->connection()->fetchFirstColumn('SELECT email FROM customer'),
        );
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function missingFieldProvider(): iterable
    {
        foreach (['email', 'password', 'salutation', 'firstName', 'lastName', 'birthday'] as $field) {
            $payload = self::validPayload();
            unset($payload[$field]);

            yield $field . ' missing' => [$field, $payload];
        }

        yield 'email empty' => ['email', self::validPayload(['email' => ''])];
        yield 'firstName only spaces' => ['firstName', self::validPayload(['firstName' => '   '])];
        yield 'lastName empty' => ['lastName', self::validPayload(['lastName' => ''])];
        yield 'birthday empty' => ['birthday', self::validPayload(['birthday' => ''])];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('missingFieldProvider')]
    public function testMissingFieldReturns422WithViolation(string $field, array $payload): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, $payload);

        $this->assertValidationProblem($client, $field);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPasswordProvider(): iterable
    {
        yield 'shorter than 12 characters' => ['Kurz-2026!x'];
        yield '12 characters but too weak' => ['aaaaaaaaaaaa'];
        yield 'longer than 4096 characters' => [str_repeat('Ab1!', 1025)];
    }

    #[DataProvider('invalidPasswordProvider')]
    public function testShortOrWeakPasswordReturns422(string $password): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload(['password' => $password]));

        $this->assertValidationProblem($client, 'password');
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function strongPasswordAtLengthBoundaryProvider(): iterable
    {
        // Pure ASCII with 12 distinct characters reaches only ~79 bits (PasswordStrength MEDIUM requires 80).
        yield 'exactly 12 characters' => ['Kx9#mQ2$vLä!', 12];
        yield 'exactly 4096 characters' => [str_repeat('Kx9#mQ2$vL7!pZ4&', 256), 4096];
    }

    #[DataProvider('strongPasswordAtLengthBoundaryProvider')]
    public function testStrongPasswordAtLengthBoundaryIsAccepted(string $password, int $boundaryLength): void
    {
        self::assertSame($boundaryLength, mb_strlen($password), 'Testdaten treffen den Grenzwert nicht.');
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload(['password' => $password]));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSalutationProvider(): iterable
    {
        yield 'unknown value' => ['mx'];
        yield 'wrong spelling' => ['Herr'];
    }

    #[DataProvider('invalidSalutationProvider')]
    public function testInvalidSalutationReturns422(string $salutation): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload(['salutation' => $salutation]));

        $this->assertValidationProblem($client, 'salutation');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nameFieldProvider(): iterable
    {
        yield 'First name' => ['firstName'];
        yield 'Last name' => ['lastName'];
    }

    #[DataProvider('nameFieldProvider')]
    public function testNameLongerThan255Returns422(string $field): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload([$field => str_repeat('a', 256)]));

        $this->assertValidationProblem($client, $field);
    }

    #[DataProvider('nameFieldProvider')]
    public function testNameWith255CharactersIsAccepted(string $field): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload([$field => str_repeat('ä', 255)]));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testFutureBirthdayReturns422(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload(['birthday' => '2026-06-16']));

        $this->assertValidationProblem($client, 'birthday');
    }

    public function testInvalidBirthdayFormatReturns422(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload(['birthday' => '17.05.1990']));

        $this->assertValidationProblem($client, 'birthday');
    }

    public function testUnder18Returns422AndExact18Accepted(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload([
            'email' => 'fast.volljaehrig@example.com',
            'birthday' => '2008-06-16',
        ]));

        $this->assertValidationProblem($client, 'birthday');

        $client->jsonRequest('POST', self::URI, self::validPayload([
            'email' => 'heute.volljaehrig@example.com',
            'birthday' => '2008-06-15',
        ]));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testPasswordIsStoredHashedOnly(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', self::URI, self::validPayload());

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertStringNotContainsString(self::PASSWORD, (string) $client->getResponse()->getContent());

        $customer = $this->findCustomer(self::EMAIL);
        self::assertNotSame(self::PASSWORD, $customer->getPassword());
        self::assertTrue($this->passwordHashMatches($customer->getPassword(), self::PASSWORD));

        $rows = $this->connection()->fetchAllAssociative('SELECT * FROM customer');
        self::assertCount(1, $rows);
        foreach ($rows[0] as $column => $value) {
            self::assertStringNotContainsString(
                self::PASSWORD,
                (string) $value,
                \sprintf('Spalte "%s" enthält das Klartext-Passwort.', $column),
            );
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function activeAccountProvider(): iterable
    {
        yield 'verified' => [true];
        yield 'unverified' => [false];
    }

    #[DataProvider('activeAccountProvider')]
    public function testActiveEmailReturns422WithEmailViolationAndKeepsRecordUnchangedAndSendsNoMail(
        bool $verified,
    ): void {
        $client = self::createClient();
        CustomerFactory::createOne([
            'email' => self::EMAIL,
            'salutation' => Salutation::Ms,
            'firstName' => 'Erika',
            'lastName' => 'Bestand',
            'birthday' => new \DateTimeImmutable('1980-01-01'),
            'verified' => $verified,
        ]);
        $rowBefore = $this->storedCustomerRow(self::EMAIL);

        $client->jsonRequest('POST', self::URI, self::validPayload(['password' => self::OTHER_PASSWORD]));

        $this->assertEmailAlreadyTakenProblem($client);
        self::assertEmailCount(0);
        CustomerFactory::repository()->assert()->count(1);
        self::assertSame($rowBefore, $this->storedCustomerRow(self::EMAIL));
    }

    public function testEmailInDifferentCaseIsRejected(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);
        $rowBefore = $this->storedCustomerRow(self::EMAIL);

        $client->jsonRequest('POST', self::URI, self::validPayload(['email' => '  Max.MUSTER@Example.com ']));

        $this->assertEmailAlreadyTakenProblem($client);
        self::assertEmailCount(0);
        CustomerFactory::repository()->assert()->count(1);
        self::assertSame($rowBefore, $this->storedCustomerRow(self::EMAIL));
    }

    public function testEmailOnlyPendingAtOtherCustomerIsAccepted(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->withPendingEmail(self::EMAIL)->create(['email' => 'andere@example.com']);

        $client->jsonRequest('POST', self::URI, self::validPayload());

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        CustomerFactory::repository()->assert()->count(2);
        self::assertSame(self::EMAIL, $this->storedCustomerRow(self::EMAIL)['email']);
        self::assertSame(self::EMAIL, $this->storedCustomerRow('andere@example.com')['pending_email']);
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail('Keine Mail'), 'To', self::EMAIL);
    }

    public function testDeletedEmailReactivatesSameRecord(): void
    {
        $client = self::createClient();
        $deletedCustomer = CustomerFactory::new()
            ->verified()
            ->withPendingEmail('offene-aenderung@example.com')
            ->deleted()
            ->create([
                'email' => self::EMAIL,
                'salutation' => Salutation::Ms,
                'firstName' => 'Erika',
                'lastName' => 'Alt',
                'birthday' => new \DateTimeImmutable('1980-01-01'),
            ]);
        $originalId = $deletedCustomer->getId()->toRfc4122();

        $client->jsonRequest('POST', self::URI, self::validPayload(['password' => self::OTHER_PASSWORD]));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame($originalId, $this->decodeJson($client)['id'] ?? null);

        CustomerFactory::repository()->assert()->count(1);
        $row = $this->storedCustomerRow(self::EMAIL);
        self::assertSame($originalId, $row['id']);
        self::assertSame('herr', $row['salutation']);
        self::assertSame('Max', $row['first_name']);
        self::assertSame('Muster', $row['last_name']);
        self::assertSame('1990-05-17', $row['birthday']);
        self::assertNull($row['deleted_at']);
        self::assertFalse($row['verified']);
        self::assertNull($row['pending_email']);
        self::assertIsString($row['password']);
        self::assertTrue($this->passwordHashMatches($row['password'], self::OTHER_PASSWORD));
        self::assertFalse($this->passwordHashMatches($row['password'], CustomerFactory::PASSWORD));

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
        self::assertStringStartsWith(
            'http://localhost/registrierung/bestaetigen?',
            VerificationLinkFromMail::url($mail),
        );
    }

    public function testFourthRegistrationWithinHourReturns429WithRetryAfter(): void
    {
        $client = self::createClient();
        // Rate limiter state lives in the kernel's ArrayAdapter; a reboot would discard it.
        $client->disableReboot();

        foreach (['erste', 'zweite', 'dritte'] as $prefix) {
            $client->jsonRequest('POST', self::URI, self::validPayload(['email' => $prefix . '@example.com']));
            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        }

        $client->jsonRequest('POST', self::URI, self::validPayload(['email' => 'vierte@example.com']));

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $problem = $this->decodeJson($client);
        self::assertSame('/problems/too-many-requests', $problem['type'] ?? null);
        self::assertIsString($problem['title'] ?? null);
        self::assertSame(429, $problem['status'] ?? null);
        $this->assertRetryAfterSeconds($client, self::RATE_LIMIT_INTERVAL_SECONDS);
        CustomerFactory::repository()->assert()->count(3);
        CustomerFactory::repository()->assert()->notExists(['email' => 'vierte@example.com']);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function validPayload(array $overrides = []): array
    {
        return [
            ...[
                'email' => self::EMAIL,
                'password' => self::PASSWORD,
                'salutation' => 'herr',
                'firstName' => 'Max',
                'lastName' => 'Muster',
                'birthday' => '1990-05-17',
            ],
            ...$overrides,
        ];
    }

    private function assertValidationProblem(KernelBrowser $client, string $expectedField): void
    {
        $fields = array_keys($this->violationMessagesByField($client));
        self::assertContains($expectedField, $fields, 'Feldfehler fehlt in violations: ' . $expectedField);

        CustomerFactory::repository()->assert()->empty();
        self::assertEmailCount(0);
    }

    private function assertEmailAlreadyTakenProblem(KernelBrowser $client): void
    {
        $messagesByField = $this->violationMessagesByField($client);
        self::assertArrayHasKey('email', $messagesByField, 'Feldfehler fehlt in violations: email');
        self::assertContains('E-Mail bereits vergeben', $messagesByField['email']);
    }

    /**
     * Checks the 422 Problem Details response and returns the messages per field.
     *
     * @return array<string, list<string>>
     */
    private function violationMessagesByField(KernelBrowser $client): array
    {
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');

        $problem = $this->decodeJson($client);
        self::assertSame('/problems/validation-failed', $problem['type'] ?? null);
        self::assertIsString($problem['title'] ?? null);
        self::assertSame(422, $problem['status'] ?? null);
        self::assertIsArray($problem['violations'] ?? null);

        $messagesByField = [];
        foreach ($problem['violations'] as $violation) {
            self::assertIsArray($violation);
            self::assertIsString($violation['field'] ?? null);
            self::assertIsString($violation['message'] ?? null);
            $messagesByField[$violation['field']][] = $violation['message'];
        }

        return $messagesByField;
    }

    /**
     * Stored state directly from the table, independent of the identity map state of the EntityManager.
     *
     * @return array<string, mixed>
     */
    private function storedCustomerRow(string $email): array
    {
        $row = $this->connection()->fetchAssociative('SELECT * FROM customer WHERE email = ?', [$email]);
        self::assertIsArray($row, 'Kein Datensatz mit E-Mail ' . $email);

        return $row;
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

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $keyOrder
     *
     * @return array<string, mixed>
     */
    private function sortedByKeys(array $data, array $keyOrder): array
    {
        $sorted = [];
        foreach ($keyOrder as $key) {
            if (\array_key_exists($key, $data)) {
                $sorted[$key] = $data[$key];
                unset($data[$key]);
            }
        }

        return [...$sorted, ...$data];
    }

    private function findCustomer(string $email): Customer
    {
        $customer = CustomerFactory::repository()->findOneBy(['email' => $email]);
        self::assertInstanceOf(Customer::class, $customer, 'Kein Customer mit E-Mail ' . $email);

        return $customer;
    }

    private function passwordHashMatches(string $storedHash, string $plainPassword): bool
    {
        $passwordHasherFactory = self::getContainer()->get(PasswordHasherFactoryInterface::class);
        self::assertInstanceOf(PasswordHasherFactoryInterface::class, $passwordHasherFactory);

        return $passwordHasherFactory->getPasswordHasher(Customer::class)->verify($storedHash, $plainPassword);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
