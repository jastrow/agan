<?php

declare(strict_types=1);

namespace App\Customer;

/**
 * Validierte Eingaben einer Registrierung, unabhängig vom Eingangskanal (API, Web).
 */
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
