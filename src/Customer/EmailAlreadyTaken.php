<?php

declare(strict_types=1);

namespace App\Customer;

use App\Api\Problem\Violations;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Einheitlicher Feldfehler, wenn die E-Mail zu einem aktiven Konto gehört (Registrierung und Profiländerung).
 */
final class EmailAlreadyTaken
{
    private const string FIELD = 'email';
    private const string MESSAGE = 'E-Mail bereits vergeben';

    public static function violation(): ValidationFailedException
    {
        return Violations::single(field: self::FIELD, message: self::MESSAGE);
    }
}
