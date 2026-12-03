<?php

declare(strict_types=1);

namespace App\Tests\Integration\Demo;

use App\Entity\Customer;
use App\Security\DemoAccess;
use App\Tests\Support\DemoAccessList;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class DemoAccessListTest extends KernelTestCase
{
    private mixed $appEnvServerBefore = null;
    private bool $appEnvWasSet = false;

    protected function setUp(): void
    {
        $this->appEnvWasSet = array_key_exists('APP_ENV', $_SERVER);
        $this->appEnvServerBefore = $_SERVER['APP_ENV'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->appEnvWasSet) {
            $_SERVER['APP_ENV'] = $this->appEnvServerBefore;
        } else {
            unset($_SERVER['APP_ENV']);
        }
        parent::tearDown();
    }

    public function testEnvDevContainsDemoAdmin(): void
    {
        $file = __DIR__ . '/../../../.env.dev';
        self::assertFileExists($file);

        $values = (new Dotenv())->parse((string) file_get_contents($file));

        self::assertSame(DemoAccessList::ADMIN_USERNAME, $values['ADMIN_USERNAME'] ?? null);
        $hash = $values['ADMIN_PASSWORD_HASH'] ?? '';
        self::assertNotSame('', $hash);
        $hasher = $this->hasherFactory()->getPasswordHasher(InMemoryUser::class);
        self::assertTrue($hasher->verify($hash, DemoAccessList::ADMIN_PASSWORD));
        self::assertSame(DemoAccess::ADMIN_PASSWORD_HASH, $hash);
    }

    public function testDemoAccessConstantsMatchTestData(): void
    {
        self::assertSame([DemoAccessList::CUSTOMER_ID, DemoAccessList::CUSTOMER2_ID], DemoAccess::CUSTOMER_IDS);
    }

    public function testMigrationCreatesVerifiedDemoCustomersInDev(): void
    {
        $_SERVER['APP_ENV'] = 'dev';
        $migration = $this->migration();
        $migration->up(new Schema());

        $sql = $migration->getSql();
        self::assertNotEmpty($sql);
        $emails = [];
        $hasher = $this->hasherFactory()->getPasswordHasher(Customer::class);
        foreach ($sql as $query) {
            self::assertStringContainsString('INSERT INTO customer', $query->getStatement());
            self::assertStringContainsString('ON CONFLICT DO NOTHING', $query->getStatement());
            $params = $query->getParameters();
            self::assertContains($params[0], [DemoAccessList::CUSTOMER_ID, DemoAccessList::CUSTOMER2_ID]);
            $emails[] = $params[1];
            self::assertTrue($hasher->verify((string) $params[2], DemoAccessList::CUSTOMER_PASSWORD));
            self::assertContains(true, $params, 'verified muss true sein');
        }
        self::assertSame([DemoAccessList::CUSTOMER_EMAIL, DemoAccessList::CUSTOMER2_EMAIL], $emails);
    }

    public function testConversionSetsNewEmailAndPasswordInDev(): void
    {
        $_SERVER['APP_ENV'] = 'dev';
        $migration = DemoAccessList::conversion($this->connection());
        $migration->up(new Schema());

        $sql = $migration->getSql();
        self::assertCount(2, $sql);
        $hasher = $this->hasherFactory()->getPasswordHasher(Customer::class);
        $expected = [
            [DemoAccessList::CUSTOMER_EMAIL, DemoAccessList::CUSTOMER_ID],
            [DemoAccessList::CUSTOMER2_EMAIL, DemoAccessList::CUSTOMER2_ID],
        ];
        foreach ($sql as $i => $query) {
            self::assertStringStartsWith('UPDATE customer', $query->getStatement());
            self::assertStringContainsString('NOT EXISTS', $query->getStatement());
            $params = $query->getParameters();
            self::assertSame($expected[$i][0], $params[0]);
            self::assertTrue($hasher->verify((string) $params[1], DemoAccessList::CUSTOMER_PASSWORD));
            self::assertSame($expected[$i][1], $params[2]);
        }
    }

    public function testConversionDownRestoresOldEmail(): void
    {
        $_SERVER['APP_ENV'] = 'dev';
        $migration = DemoAccessList::conversion($this->connection());
        $migration->down(new Schema());

        $emails = array_map(static fn ($query): mixed => $query->getParameters()[0], $migration->getSql());
        self::assertSame(['demo@agan.localhost', 'demo2@agan.localhost'], $emails);
    }

    #[DataProvider('environmentsWithoutDemoProvider')]
    public function testConversionIsEmptyOutsideDev(string $environment): void
    {
        $_SERVER['APP_ENV'] = $environment;
        $migration = DemoAccessList::conversion($this->connection());

        $migration->up(new Schema());
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }

    #[DataProvider('environmentsWithoutDemoProvider')]
    public function testMigrationIsEmptyOutsideDev(string $environment): void
    {
        $_SERVER['APP_ENV'] = $environment;
        $migration = $this->migration();

        $migration->up(new Schema());
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function environmentsWithoutDemoProvider(): iterable
    {
        yield 'test' => ['test'];
        yield 'prod' => ['prod'];
    }

    private function hasherFactory(): PasswordHasherFactoryInterface
    {
        $factory = self::getContainer()->get('security.password_hasher_factory');
        self::assertInstanceOf(PasswordHasherFactoryInterface::class, $factory);

        return $factory;
    }

    private function migration(): AbstractMigration
    {
        return DemoAccessList::migration($this->connection());
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
