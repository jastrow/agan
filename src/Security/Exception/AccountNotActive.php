<?php

declare(strict_types=1);

namespace App\Security\Exception;

use Symfony\Component\Security\Core\Exception\AccountStatusException;

/**
 * Konto unbestätigt oder gelöscht. Bewusst keine CustomUserMessage…-Exception:
 * Der Client erhält dieselbe generische Antwort wie bei falschem Passwort.
 */
final class AccountNotActive extends AccountStatusException
{
    public function getMessageKey(): string
    {
        return 'Account is not active.';
    }
}
