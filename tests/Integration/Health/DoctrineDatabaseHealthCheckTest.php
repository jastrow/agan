<?php

declare(strict_types=1);

namespace App\Tests\Integration\Health;

use App\Health\DatabaseHealthCheckInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineDatabaseHealthCheckTest extends KernelTestCase
{
    public function testIsHealthyAgainstRealDatabase(): void
    {
        self::bootKernel();

        $healthCheck = self::getContainer()->get(DatabaseHealthCheckInterface::class);
        self::assertInstanceOf(DatabaseHealthCheckInterface::class, $healthCheck);

        self::assertTrue($healthCheck->isHealthy());
    }
}
