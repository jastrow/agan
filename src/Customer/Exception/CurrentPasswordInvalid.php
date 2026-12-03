<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/** The current password required for an email change is missing or wrong. */
final class CurrentPasswordInvalid extends \DomainException
{
    public const string FIELD = 'currentPassword';

    public static function missing(): self
    {
        return new self('Aktuelles Passwort fehlt');
    }

    public static function wrong(): self
    {
        return new self('Aktuelles Passwort ist falsch');
    }
}
