<?php

declare(strict_types=1);

namespace App\Health;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;

final readonly class DoctrineDatabaseHealthCheck implements DatabaseHealthCheckInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function isHealthy(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (DbalException) {
            return false;
        }
    }
}
