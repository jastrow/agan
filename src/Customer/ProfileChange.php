<?php

declare(strict_types=1);

namespace App\Customer;

/**
 * Gewünschte Profiländerung; null bedeutet „nicht gesendet“ und lässt das Feld unverändert.
 */
final readonly class ProfileChange
{
    public function __construct(
        public ?string $email = null,
        public ?Salutation $salutation = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?\DateTimeImmutable $birthday = null,
        public ?string $currentPassword = null,
    ) {
    }
}
