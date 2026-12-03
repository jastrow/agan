<?php

declare(strict_types=1);

namespace App\Api\Problem;

use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** Field errors from business logic (e.g. "email already taken"), answered like validator errors with 422. */
final class Violations
{
    public static function single(string $field, string $message): ValidationFailedException
    {
        return new ValidationFailedException(value: null, violations: new ConstraintViolationList([
            new ConstraintViolation(
                message: $message,
                messageTemplate: $message,
                parameters: [],
                root: null,
                propertyPath: $field,
                invalidValue: null,
            ),
        ]));
    }
}
