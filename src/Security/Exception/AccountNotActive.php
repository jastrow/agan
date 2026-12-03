<?php

declare(strict_types=1);

namespace App\Security\Exception;

use Symfony\Component\Security\Core\Exception\AccountStatusException;

/**
 * Account unconfirmed or deleted. Deliberately no CustomUserMessage… exception:
 * the client receives the same generic response as for a wrong password.
 */
final class AccountNotActive extends AccountStatusException
{
    public function getMessageKey(): string
    {
        return 'Account is not active.';
    }
}
