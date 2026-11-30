<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\DemoZugaenge;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class DemoZugaengeLoginTest extends WebTestCase
{
    public function testDemoAdminIstInTestNichtAktiv(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', '/api/v1/admin/login', [
            'username' => DemoZugaenge::ADMIN_USERNAME,
            'password' => DemoZugaenge::ADMIN_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testDemoCustomerExistiertInTestNicht(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => DemoZugaenge::CUSTOMER_EMAIL,
            'password' => DemoZugaenge::CUSTOMER_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testMigrierterDemoCustomerWirdInTestAbgelehnt(): void
    {
        $client = self::createClient();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        $vorher = $_SERVER['APP_ENV'] ?? null;
        $_SERVER['APP_ENV'] = 'dev';
        try {
            $migration = DemoZugaenge::migration($connection);
            $migration->up(new Schema());
        } finally {
            $_SERVER['APP_ENV'] = $vorher;
        }
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => DemoZugaenge::CUSTOMER2_EMAIL,
            'password' => DemoZugaenge::CUSTOMER_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertStringNotContainsString('demo', strtolower((string) $client->getResponse()->getContent()));
    }
}
