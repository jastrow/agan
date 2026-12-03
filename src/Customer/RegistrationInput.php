<?php

declare(strict_types=1);

namespace App\Customer;

/** Validated input of a registration, independent of the entry channel (API, web). */
final readonly class RegistrationInput
{
    public function __construct(
        public string $email,
        public string $password,
        public Salutation $salutation,
        public string $firstName,
        public string $lastName,
        public \DateTimeImmutable $birthday,
    ) {
    }
}
