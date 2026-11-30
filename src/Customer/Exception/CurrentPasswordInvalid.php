<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/**
 * Das für eine E-Mail-Änderung nötige aktuelle Passwort fehlt oder ist falsch.
 */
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
