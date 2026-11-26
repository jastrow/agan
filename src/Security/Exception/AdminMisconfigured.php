<?php

declare(strict_types=1);

namespace App\Security\Exception;

use Symfony\Component\Security\Core\Exception\AccountStatusException;

/**
 * ADMIN_USERNAME ist eine UUID und könnte mit einer Customer-ID kollidieren. Bewusst keine CustomUserMessage…:
 * Der Client erhält dieselbe generische Antwort wie bei falschem Passwort.
 */
final class AdminMisconfigured extends AccountStatusException
{
    public function getMessageKey(): string
    {
        return 'Admin is misconfigured.';
    }
}
