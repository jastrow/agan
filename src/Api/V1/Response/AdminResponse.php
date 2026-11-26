<?php

declare(strict_types=1);

namespace App\Api\V1\Response;

/**
 * Angemeldeter Admin; es gibt genau einen, daher nur der Username.
 */
final readonly class AdminResponse
{
    public function __construct(public string $username)
    {
    }
}
