<?php

declare(strict_types=1);

namespace App\Api\Problem;

use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Feldfehler aus Fachlogik (z. B. „E-Mail bereits vergeben“), beantwortet wie Validator-Fehler mit 422.
 */
final class Violations
{
    public static function single(string $field, string $message): ValidationFailedException
    {
        return new ValidationFailedException(null, new ConstraintViolationList([
            new ConstraintViolation($message, $message, [], null, $field, null),
        ]));
    }
}
