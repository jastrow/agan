<?php

declare(strict_types=1);

namespace App\Customer\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/**
 * Bestätigungslink abgelehnt; der Grund wird als eigener Problem-Typ (400) beantwortet.
 */
final class EmailVerificationFailed extends \RuntimeException implements ProblemDetailsExceptionInterface
{
    private function __construct(private readonly ProblemType $problemType)
    {
        parent::__construct($problemType->title());
    }

    public static function invalidLink(): self
    {
        return new self(ProblemType::VerificationLinkInvalid);
    }

    public static function expiredLink(): self
    {
        return new self(ProblemType::VerificationLinkExpired);
    }

    /**
     * Link war gültig, ist aber durch einen neueren Link, eine andere Adresse oder eine erfolgte Bestätigung überholt.
     */
    public static function supersededLink(): self
    {
        return new self(ProblemType::VerificationLinkSuperseded);
    }

    public static function accountDeleted(): self
    {
        return new self(ProblemType::VerificationAccountDeleted);
    }

    /**
     * Ausstehende Adresse gehört inzwischen einem anderen (aktiven oder gelöschten) Konto.
     */
    public static function emailAlreadyTaken(): self
    {
        return new self(ProblemType::EmailAlreadyTaken);
    }

    public function getProblemType(): ProblemType
    {
        return $this->problemType;
    }
}
