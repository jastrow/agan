<?php

declare(strict_types=1);

namespace App\Health;

interface DatabaseHealthCheckInterface
{
    public function isHealthy(): bool;
}
