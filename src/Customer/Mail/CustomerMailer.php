<?php

declare(strict_types=1);

namespace App\Customer\Mail;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;

/** Plain-text mails to customers (German). The sender comes globally from the mailer configuration. */
final readonly class CustomerMailer
{
    public function __construct(private MailerInterface $mailer)
    {
    }

    public function sendEmailVerification(string $recipient, VerifyEmailSignatureComponents $signature): void
    {
        $validHours = $this->hoursUntilExpiry($signature);

        $text = <<<TEXT
            Hallo,

            bitte bestätige deine E-Mail-Adresse über folgenden Link:

            {$signature->getSignedUrl()}

            Der Link ist {$validHours} Stunden gültig.

            Falls du dich nicht registriert hast, ignoriere diese E-Mail.
            TEXT;

        $this->mailer->send(
            (new Email())
                ->to($recipient)
                ->subject('Bitte bestätige deine E-Mail-Adresse')
                ->text($text),
        );
    }

    public function sendPasswordReset(string $recipient, string $resetUrl, int $validMinutes): void
    {
        $text = <<<TEXT
            Hallo,

            über folgenden Link kannst du ein neues Passwort festlegen:

            {$resetUrl}

            Der Link ist {$validMinutes} Minuten gültig und nur einmal verwendbar.

            Falls du kein neues Passwort angefordert hast, ignoriere diese E-Mail.
            TEXT;

        $this->mailer->send(
            (new Email())
                ->to($recipient)
                ->subject('Passwort zurücksetzen')
                ->text($text),
        );
    }

    private function hoursUntilExpiry(VerifyEmailSignatureComponents $signature): int
    {
        $interval = $signature->getExpiresAtIntervalInstance();

        return (int) $interval->days * 24 + $interval->h;
    }
}
