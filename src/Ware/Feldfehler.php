<?php

declare(strict_types=1);

namespace App\Ware;

use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Sammelt Feldfehler aus der Fachlogik, damit sie gemeinsam als 422 gemeldet werden.
 */
final class Feldfehler
{
    private ConstraintViolationList $violations;

    public function __construct()
    {
        $this->violations = new ConstraintViolationList();
    }

    public function hinzufuegen(string $feld, string $meldung): void
    {
        $this->violations->add(
            new ConstraintViolation(
                message: $meldung,
                messageTemplate: $meldung,
                parameters: [],
                root: null,
                propertyPath: $feld,
                invalidValue: null,
            ),
        );
    }

    /**
     * @throws ValidationFailedException
     */
    public function werfenFallsVorhanden(): void
    {
        if (\count($this->violations) > 0) {
            throw new ValidationFailedException(value: null, violations: $this->violations);
        }
    }
}
