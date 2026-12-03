<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\DemoAccessList;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class DemoAccessLoginTest extends WebTestCase
{
    public function testDemoAdminIsNotActiveInTest(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', '/api/v1/admin/login', [
            'username' => DemoAccessList::ADMIN_USERNAME,
            'password' => DemoAccessList::ADMIN_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testDemoCustomerDoesNotExistInTest(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => DemoAccessList::CUSTOMER_EMAIL,
            'password' => DemoAccessList::CUSTOMER_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testMigratedDemoCustomerIsRejectedInTest(): void
    {
        $client = self::createClient();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        $before = $_SERVER['APP_ENV'] ?? null;
        $_SERVER['APP_ENV'] = 'dev';
        try {
            $migration = DemoAccessList::migration($connection);
            $migration->up(new Schema());
        } finally {
            $_SERVER['APP_ENV'] = $before;
        }
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }

        $client->jsonRequest('POST', '/api/v1/auth/login', [
            'email' => DemoAccessList::CUSTOMER2_EMAIL,
            'password' => DemoAccessList::CUSTOMER_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertStringNotContainsString('demo', strtolower((string) $client->getResponse()->getContent()));
    }
}
