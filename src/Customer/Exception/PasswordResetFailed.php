<?php

declare(strict_types=1);

namespace App\Customer\Exception;

/**
 * Reset-Token abgelehnt; der Grund steht in reason().
 */
final class PasswordResetFailed extends \RuntimeException
{
    private function __construct(private readonly PasswordResetFailureReason $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function invalidToken(): self
    {
        return new self(PasswordResetFailureReason::InvalidToken, 'Reset-Token ungültig');
    }

    public static function expiredToken(): self
    {
        return new self(PasswordResetFailureReason::ExpiredToken, 'Reset-Token abgelaufen');
    }

    public function reason(): PasswordResetFailureReason
    {
        return $this->reason;
    }
}
