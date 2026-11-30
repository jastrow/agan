<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/**
 * Bestätigungslink abgelehnt; der Grund steht in reason().
 */
final class EmailVerificationFailed extends \RuntimeException
{
    private function __construct(private readonly EmailVerificationFailureReason $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function invalidLink(): self
    {
        return new self(EmailVerificationFailureReason::InvalidLink, 'Bestätigungslink ungültig');
    }

    public static function expiredLink(): self
    {
        return new self(EmailVerificationFailureReason::ExpiredLink, 'Bestätigungslink abgelaufen');
    }

    public static function supersededLink(): self
    {
        return new self(EmailVerificationFailureReason::SupersededLink, 'Bestätigungslink nicht mehr gültig');
    }

    public static function accountDeleted(): self
    {
        return new self(EmailVerificationFailureReason::AccountDeleted, 'Konto gelöscht');
    }

    public static function emailAlreadyTaken(): self
    {
        return new self(EmailVerificationFailureReason::EmailAlreadyTaken, 'E-Mail bereits vergeben');
    }

    public function reason(): EmailVerificationFailureReason
    {
        return $this->reason;
    }
}
