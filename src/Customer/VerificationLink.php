<?php

declare(strict_types=1);

namespace App\Customer;

/**
 * Parameter eines Bestätigungslinks, unverändert als Strings (Grundlage der Signaturprüfung).
 */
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
