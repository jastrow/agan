<?php

declare(strict_types=1);

namespace App\Api\V1\Response;

/** Logged-in admin; there is exactly one, hence only the username. */
final readonly class AdminResponse
{
    public function __construct(public string $username)
    {
    }
}
