<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use App\Customer\EmailVerificationPurpose;
use App\Customer\VerificationLink;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Query parameters of the confirmation link, unchanged as strings (basis of the signature check).
 * Defaults '' instead of null: missing fields end up at NotBlank and get a German field message.
 */
final readonly class VerifyEmailRequest
{
    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'ID fehlt'),
            new Assert\Uuid(message: 'ID ist keine gültige UUID'),
        ])]
        public string $id = '',
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Zweck fehlt'),
            new Assert\Choice(
                callback: [EmailVerificationPurpose::class, 'values'],
                message: 'Zweck ist unbekannt',
            ),
        ])]
        public string $purpose = '',
        #[Assert\NotBlank(message: 'Nonce fehlt')]
        public string $nonce = '',
        #[Assert\NotBlank(message: 'Ablaufzeitpunkt fehlt')]
        public string $expires = '',
        #[Assert\NotBlank(message: 'Token fehlt')]
        public string $token = '',
        #[Assert\NotBlank(message: 'Signatur fehlt')]
        public string $signature = '',
    ) {
    }

    public function toInput(): VerificationLink
    {
        return new VerificationLink(
            id: $this->id,
            purpose: $this->purpose,
            nonce: $this->nonce,
            expires: $this->expires,
            token: $this->token,
            signature: $this->signature,
        );
    }
}
