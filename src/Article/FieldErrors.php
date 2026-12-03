<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** Collects field errors from business logic so that they are reported together as 422. */
final class FieldErrors
{
    private ConstraintViolationList $violations;

    public function __construct()
    {
        $this->violations = new ConstraintViolationList();
    }

    public function add(string $field, string $message): void
    {
        $this->violations->add(
            new ConstraintViolation(
                message: $message,
                messageTemplate: $message,
                parameters: [],
                root: null,
                propertyPath: $field,
                invalidValue: null,
            ),
        );
    }

    /**
     * @throws ValidationFailedException
     */
    public function throwIfAny(): void
    {
        if (\count($this->violations) > 0) {
            throw new ValidationFailedException(value: null, violations: $this->violations);
        }
    }
}
