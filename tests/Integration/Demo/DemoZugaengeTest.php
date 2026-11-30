<?php

declare(strict_types=1);

namespace App\Tests\Integration\Demo;

use App\Entity\Customer;
use App\Tests\Support\DemoZugaenge;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use App\Security\DemoZugang;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class DemoZugaengeTest extends KernelTestCase
{
    private mixed $appEnvServerVorher = null;
    private bool $appEnvGesetzt = false;

    protected function setUp(): void
    {
        $this->appEnvGesetzt = array_key_exists('APP_ENV', $_SERVER);
        $this->appEnvServerVorher = $_SERVER['APP_ENV'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->appEnvGesetzt) {
            $_SERVER['APP_ENV'] = $this->appEnvServerVorher;
        } else {
            unset($_SERVER['APP_ENV']);
        }
        parent::tearDown();
    }

    public function testEnvDevEnthaeltDemoAdmin(): void
    {
        $datei = __DIR__ . '/../../../.env.dev';
        self::assertFileExists($datei);

        $werte = (new Dotenv())->parse((string) file_get_contents($datei));

        self::assertSame(DemoZugaenge::ADMIN_USERNAME, $werte['ADMIN_USERNAME'] ?? null);
        $hash = $werte['ADMIN_PASSWORD_HASH'] ?? '';
        self::assertNotSame('', $hash);
        $hasher = $this->hasherFactory()->getPasswordHasher(InMemoryUser::class);
        self::assertTrue($hasher->verify($hash, DemoZugaenge::ADMIN_PASSWORD));
        self::assertSame(DemoZugang::ADMIN_PASSWORD_HASH, $hash);
    }

    public function testDemoZugangKonstantenPassenZuDenTestDaten(): void
    {
        self::assertSame([DemoZugaenge::CUSTOMER_ID, DemoZugaenge::CUSTOMER2_ID], DemoZugang::CUSTOMER_IDS);
    }

    public function testMigrationLegtInDevBestaetigteDemoCustomerAn(): void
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
            self::assertContains($params[0], [DemoZugaenge::CUSTOMER_ID, DemoZugaenge::CUSTOMER2_ID]);
            $emails[] = $params[1];
            self::assertTrue($hasher->verify((string) $params[2], DemoZugaenge::CUSTOMER_PASSWORD));
            self::assertContains(true, $params, 'verified muss true sein');
        }
        self::assertSame([DemoZugaenge::CUSTOMER_EMAIL, DemoZugaenge::CUSTOMER2_EMAIL], $emails);
    }

    public function testUmstellungSetztInDevNeueEmailUndPasswort(): void
    {
        $_SERVER['APP_ENV'] = 'dev';
        $migration = DemoZugaenge::umstellung($this->connection());
        $migration->up(new Schema());

        $sql = $migration->getSql();
        self::assertCount(2, $sql);
        $hasher = $this->hasherFactory()->getPasswordHasher(Customer::class);
        $erwartet = [
            [DemoZugaenge::CUSTOMER_EMAIL, DemoZugaenge::CUSTOMER_ID],
            [DemoZugaenge::CUSTOMER2_EMAIL, DemoZugaenge::CUSTOMER2_ID],
        ];
        foreach ($sql as $i => $query) {
            self::assertStringStartsWith('UPDATE customer', $query->getStatement());
            self::assertStringContainsString('NOT EXISTS', $query->getStatement());
            $params = $query->getParameters();
            self::assertSame($erwartet[$i][0], $params[0]);
            self::assertTrue($hasher->verify((string) $params[1], DemoZugaenge::CUSTOMER_PASSWORD));
            self::assertSame($erwartet[$i][1], $params[2]);
        }
    }

    public function testUmstellungDownStelltAlteEmailWiederHer(): void
    {
        $_SERVER['APP_ENV'] = 'dev';
        $migration = DemoZugaenge::umstellung($this->connection());
        $migration->down(new Schema());

        $emails = array_map(static fn ($query): mixed => $query->getParameters()[0], $migration->getSql());
        self::assertSame(['demo@agan.localhost', 'demo2@agan.localhost'], $emails);
    }

    #[DataProvider('umgebungenOhneDemoProvider')]
    public function testUmstellungIstAusserhalbVonDevLeer(string $umgebung): void
    {
        $_SERVER['APP_ENV'] = $umgebung;
        $migration = DemoZugaenge::umstellung($this->connection());

        $migration->up(new Schema());
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }

    #[DataProvider('umgebungenOhneDemoProvider')]
    public function testMigrationIstAusserhalbVonDevLeer(string $umgebung): void
    {
        $_SERVER['APP_ENV'] = $umgebung;
        $migration = $this->migration();

        $migration->up(new Schema());
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function umgebungenOhneDemoProvider(): iterable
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
        return DemoZugaenge::migration($this->connection());
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
