<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * German message for the last login error; reveals neither whether username/email or password was wrong
 * nor anything about the account status.
 */
final readonly class LoginErrorMessage
{
    public function forError(?AuthenticationException $error, string $defaultText): ?string
    {
        if (null === $error) {
            return null;
        }

        if ($error instanceof TooManyLoginAttemptsAuthenticationException) {
            $minutes = $error->getMessageData()['%minutes%'] ?? 0;

            return sprintf(
                'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in %d Minuten erneut versuchen.',
                is_numeric($minutes) ? (int) $minutes : 0,
            );
        }

        if ($error instanceof InvalidCsrfTokenException) {
            return 'Das Formular ist abgelaufen. Bitte erneut anmelden.';
        }

        return $defaultText;
    }
}
