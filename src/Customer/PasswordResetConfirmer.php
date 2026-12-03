<?php

declare(strict_types=1);

namespace App\Customer;

use App\Customer\Exception\PasswordResetFailed;
use App\Entity\Customer;
use SymfonyCasts\Bundle\ResetPassword\Exception\ExpiredResetPasswordTokenException;
use SymfonyCasts\Bundle\ResetPassword\Exception\InvalidResetPasswordTokenException;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Checks the reset token and sets the new password.
 * PasswordChanger removes all reset requests in the same transaction (token thereby consumed)
 * and invalidates all refresh tokens.
 */
final readonly class PasswordResetConfirmer
{
    /**
     * @param ResetPasswordHelperInterface<Customer> $resetPasswordHelper
     */
    public function __construct(
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private PasswordChanger $passwordChanger,
    ) {
    }

    /**
     * @throws PasswordResetFailed
     */
    public function confirm(string $resetToken, string $newPlainPassword): void
    {
        try {
            $customer = $this->resetPasswordHelper->validateTokenAndFetchUser($resetToken);
        } catch (ExpiredResetPasswordTokenException) {
            throw PasswordResetFailed::expiredToken();
        } catch (InvalidResetPasswordTokenException) {
            throw PasswordResetFailed::invalidToken();
        }

        if ($customer->isDeleted() || !$customer->isVerified()) {
            throw PasswordResetFailed::invalidToken();
        }

        $this->passwordChanger->change(customer: $customer, newPlainPassword: $newPlainPassword);
    }
}
