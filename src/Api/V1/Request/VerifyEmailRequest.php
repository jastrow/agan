<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use App\Customer\EmailVerificationPurpose;
use App\Customer\VerificationLink;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Query-Parameter des Bestätigungslinks, unverändert als Strings (Grundlage der Signaturprüfung).
 * Defaults '' statt null: fehlende Felder landen bei NotBlank und erhalten eine deutsche Feldmeldung.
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

    public function zuEingabe(): VerificationLink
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
