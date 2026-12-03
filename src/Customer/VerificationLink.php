<?php

declare(strict_types=1);

namespace App\Customer;

/** Parameters of a confirmation link, unchanged as strings (basis of the signature check). */
final readonly class VerificationLink
{
    public function __construct(
        public string $id,
        public string $purpose,
        public string $nonce,
        public string $expires,
        public string $token,
        public string $signature,
    ) {
    }
}
