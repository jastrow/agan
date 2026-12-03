<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

final class ProfileTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PROFILE_URI = '/api/v1/me';
    private const array PROFILE_FIELDS = [
        'id',
        'email',
        'pendingEmail',
        'salutation',
        'firstName',
        'lastName',
        'birthday',
    ];

    public function testGetReturnsProfile(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create([
            'email' => 'max.muster@example.com',
            'salutation' => Salutation::from('divers'),
            'firstName' => 'Max',
            'lastName' => 'Muster',
            'birthday' => new \DateTimeImmutable('1990-05-17'),
        ]);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $profile = $this->decodeJsonResponse($client);
        self::assertEqualsCanonicalizing(self::PROFILE_FIELDS, array_keys($profile));
        self::assertSame([
            'id' => $customer->getId()->toRfc4122(),
            'email' => 'max.muster@example.com',
            'pendingEmail' => null,
            'salutation' => 'divers',
            'firstName' => 'Max',
            'lastName' => 'Muster',
            'birthday' => '1990-05-17',
        ], array_intersect_key($profile, array_flip(self::PROFILE_FIELDS)));

        $rawBody = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsStringIgnoringCase('password', $rawBody);
        self::assertStringNotContainsString($customer->getPassword(), $rawBody);
    }

    public function testPendingEmailIsNullWhenNone(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $profile = $this->decodeJsonResponse($client);
        self::assertArrayHasKey('pendingEmail', $profile);
        self::assertNull($profile['pendingEmail']);
    }

    public function testPendingEmailIsShownWhenSet(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()
            ->verified()
            ->withPendingEmail('neue-adresse@example.com')
            ->create(['email' => 'alte-adresse@example.com']);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $profile = $this->decodeJsonResponse($client);
        self::assertSame('alte-adresse@example.com', $profile['email'] ?? null);
        self::assertSame('neue-adresse@example.com', $profile['pendingEmail'] ?? null);
    }

    public function testGetShowsOnlyOwnProfile(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'andere@example.com']);
        $customer = CustomerFactory::new()->verified()->create(['email' => 'ich@example.com']);

        $client->request('GET', self::PROFILE_URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $profile = $this->decodeJsonResponse($client);
        self::assertSame($customer->getId()->toRfc4122(), $profile['id'] ?? null);
        self::assertSame('ich@example.com', $profile['email'] ?? null);
    }

    public function testPatchUpdatesSentFieldsOnly(): void
    {
        $client = self::createClient();
        $customer = $this->createSampleCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest('PATCH', self::PROFILE_URI, ['firstName' => 'Moritz'], $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $profile = $this->decodeJsonResponse($client);
        self::assertEqualsCanonicalizing(self::PROFILE_FIELDS, array_keys($profile));
        self::assertSame([
            'id' => $customer->getId()->toRfc4122(),
            'email' => 'max.muster@example.com',
            'pendingEmail' => null,
            'salutation' => 'herr',
            'firstName' => 'Moritz',
            'lastName' => 'Muster',
            'birthday' => '1990-05-17',
        ], array_intersect_key($profile, array_flip(self::PROFILE_FIELDS)));
        self::assertSame(
            [...$rowBefore, 'first_name' => 'Moritz'],
            $this->storedCustomerRow($customer),
            'Nur das gesendete Feld darf sich ändern.',
        );
        self::assertEmailCount(0);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['salutation' => 'frau', 'lastName' => 'Neumann', 'birthday' => '1985-12-24'],
            $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $profile = $this->decodeJsonResponse($client);
        self::assertSame('frau', $profile['salutation'] ?? null);
        self::assertSame('Moritz', $profile['firstName'] ?? null);
        self::assertSame('Neumann', $profile['lastName'] ?? null);
        self::assertSame('1985-12-24', $profile['birthday'] ?? null);
        self::assertSame(
            [
                ...$rowBefore,
                'salutation' => 'frau',
                'first_name' => 'Moritz',
                'last_name' => 'Neumann',
                'birthday' => '1985-12-24',
            ],
            $this->storedCustomerRow($customer),
        );
        self::assertEmailCount(0);
    }

    public function testPatchAcceptsBoundaryValues(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $customer = $this->createSampleCustomer();
        $longestName = str_repeat('ä', 255);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['firstName' => $longestName, 'lastName' => $longestName, 'birthday' => '2008-06-15'],
            $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $storedRow = $this->storedCustomerRow($customer);
        self::assertSame($longestName, $storedRow['first_name']);
        self::assertSame($longestName, $storedRow['last_name']);
        self::assertSame('2008-06-15', $storedRow['birthday']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function patchableFieldProvider(): iterable
    {
        foreach (['salutation', 'firstName', 'lastName', 'birthday', 'email'] as $field) {
            yield $field => [$field];
        }
    }

    #[DataProvider('patchableFieldProvider')]
    public function testPatchWithNullReturns422AndKeepsData(string $field): void
    {
        $client = self::createClient();
        $customer = $this->createSampleCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['lastName' => 'Neumann', $field => null, 'currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeaderFor($customer),
        );

        $this->assertValidationProblemForField($client, $field);
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertEmailCount(0);
    }

    /**
     * Reference date for birthdays: 2026-06-15 (MockClock).
     *
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPatchDataProvider(): iterable
    {
        yield 'Salutation unknown' => ['salutation', 'herrr'];
        yield 'Salutation empty' => ['salutation', ''];
        yield 'First name empty' => ['firstName', ''];
        yield 'First name only spaces' => ['firstName', '   '];
        yield 'First name longer than 255' => ['firstName', str_repeat('a', 256)];
        yield 'Last name empty' => ['lastName', ''];
        yield 'Last name only spaces' => ['lastName', '   '];
        yield 'Last name longer than 255' => ['lastName', str_repeat('a', 256)];
        yield 'Birthday in the future' => ['birthday', '2026-06-16'];
        yield 'Birthday younger than 18' => ['birthday', '2008-06-16'];
        yield 'Birthday wrong format' => ['birthday', '17.05.1990'];
        yield 'Birthday empty' => ['birthday', ''];
        yield 'Email invalid format' => ['email', 'keine-email-adresse'];
        yield 'Email empty' => ['email', ''];
        yield 'Email longer than 254' => ['email', str_repeat('a', 243) . '@example.com'];
    }

    #[DataProvider('invalidPatchDataProvider')]
    public function testPatchWithInvalidDataReturns422AndKeepsData(string $field, string $invalidValue): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $customer = $this->createSampleCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->jsonRequest(
            'PATCH',
            self::PROFILE_URI,
            ['lastName' => 'Neumann', $field => $invalidValue, 'currentPassword' => CustomerFactory::PASSWORD],
            $this->bearerHeaderFor($customer),
        );

        $this->assertValidationProblemForField($client, $field);
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
        self::assertEmailCount(0);
    }

    public function testPatchRequiresJson(): void
    {
        $client = self::createClient();
        $customer = $this->createSampleCustomer();
        $rowBefore = $this->storedCustomerRow($customer);

        $client->request(
            'PATCH',
            self::PROFILE_URI,
            ['firstName' => 'Moritz'],
            server: [...$this->bearerHeaderFor($customer), 'CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
        );

        $this->assertProblem($client, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'about:blank');
        self::assertSame($rowBefore, $this->storedCustomerRow($customer));
    }

    private function createSampleCustomer(): Customer
    {
        return CustomerFactory::new()->verified()->create([
            'email' => 'max.muster@example.com',
            'salutation' => Salutation::from('herr'),
            'firstName' => 'Max',
            'lastName' => 'Muster',
            'birthday' => new \DateTimeImmutable('1990-05-17'),
        ]);
    }

    /**
     * Stored state directly from the table, independent of the identity map state of the EntityManager.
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
}
