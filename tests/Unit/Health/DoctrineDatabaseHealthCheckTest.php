<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health;

use App\Health\DoctrineDatabaseHealthCheck;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\TestCase;

final class DoctrineDatabaseHealthCheckTest extends TestCase
{
    public function testIsHealthyWhenQuerySucceeds(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('executeQuery')
            ->with('SELECT 1')
            ->willReturn($this->createStub(Result::class));

        self::assertTrue((new DoctrineDatabaseHealthCheck($connection))->isHealthy());
    }

    public function testIsNotHealthyWhenDatabaseIsUnreachable(): void
    {
        $driverException = new class ('Connection refused') extends AbstractException {
        };
        $connection = $this->createStub(Connection::class);
        $connection->method('executeQuery')
            ->willThrowException(new ConnectionException($driverException, null));

        self::assertFalse((new DoctrineDatabaseHealthCheck($connection))->isHealthy());
    }
}
