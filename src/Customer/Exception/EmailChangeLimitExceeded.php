<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/**
 * Zu viele E-Mail-Änderungen in kurzer Zeit.
 */
final class EmailChangeLimitExceeded extends \DomainException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Zu viele E-Mail-Änderungen');
    }
}
