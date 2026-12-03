<?php

declare(strict_types=1);

namespace App\Customer;

/** Signed purpose of a confirmation link: determines which address (email or pendingEmail) is confirmed. */
enum EmailVerificationPurpose: string
{
    case Registration = 'registration';
    case EmailChange = 'email_change';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(callback: static fn (self $purpose): string => $purpose->value, array: self::cases());
    }
}
