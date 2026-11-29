<?php

declare(strict_types=1);

namespace App\Api\Problem;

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
        $this->violations->add(new ConstraintViolation($meldung, $meldung, [], null, $feld, null));
    }

    /**
     * @throws ValidationFailedException
     */
    public function werfenFallsVorhanden(): void
    {
        if (\count($this->violations) > 0) {
            throw new ValidationFailedException(null, $this->violations);
        }
    }
}
