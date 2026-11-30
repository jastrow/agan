<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Deutsche Meldung zum letzten Login-Fehler; verrät weder, ob Benutzername/E-Mail oder Passwort falsch war,
 * noch etwas über den Kontostatus.
 */
final readonly class LoginFehlermeldung
{
    public function fuer(?AuthenticationException $fehler, string $standardText): ?string
    {
        if (null === $fehler) {
            return null;
        }

        if ($fehler instanceof TooManyLoginAttemptsAuthenticationException) {
            $minuten = $fehler->getMessageData()['%minutes%'] ?? 0;

            return sprintf(
                'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in %d Minuten erneut versuchen.',
                is_numeric($minuten) ? (int) $minuten : 0,
            );
        }

        if ($fehler instanceof InvalidCsrfTokenException) {
            return 'Das Formular ist abgelaufen. Bitte erneut anmelden.';
        }

        return $standardText;
    }
}
