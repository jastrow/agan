<?php

declare(strict_types=1);

namespace App\Customer;

/**
 * Signierter Zweck eines Bestätigungslinks: legt fest, welche Adresse (email oder pendingEmail) bestätigt wird.
 */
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
