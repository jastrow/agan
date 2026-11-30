<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/**
 * Die E-Mail gehört zu einem aktiven Konto (Registrierung und Profiländerung).
 */
final class EmailAlreadyTaken extends \DomainException
{
    public const string FIELD = 'email';

    public function __construct()
    {
        parent::__construct('E-Mail bereits vergeben');
    }
}
