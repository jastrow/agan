<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/** Too many email changes in a short time. */
final class EmailChangeLimitExceeded extends \DomainException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Zu viele E-Mail-Änderungen');
    }
}
