<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/** The email belongs to an active account (registration and profile change). */
final class EmailAlreadyTaken extends \DomainException
{
    public const string FIELD = 'email';

    public function __construct()
    {
        parent::__construct('E-Mail bereits vergeben');
    }
}
