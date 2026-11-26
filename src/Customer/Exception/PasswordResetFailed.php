<?php

declare(strict_types=1);

namespace App\Customer\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/**
 * Reset-Token abgelehnt; der Grund wird als eigener Problem-Typ (400) beantwortet.
 */
final class PasswordResetFailed extends \RuntimeException implements ProblemDetailsExceptionInterface
{
    private function __construct(private readonly ProblemType $problemType)
    {
        parent::__construct($problemType->title());
    }

    /**
     * Token unbekannt, manipuliert, bereits benutzt oder Konto inzwischen gelöscht bzw. unbestätigt.
     */
    public static function invalidToken(): self
    {
        return new self(ProblemType::ResetTokenInvalid);
    }

    public static function expiredToken(): self
    {
        return new self(ProblemType::ResetTokenExpired);
    }

    public function getProblemType(): ProblemType
    {
        return $this->problemType;
    }
}
