<?php

declare(strict_types=1);

namespace App\Security\Exception;

use Symfony\Component\Security\Core\Exception\AccountStatusException;

/**
 * ADMIN_USERNAME is a UUID and could collide with a customer ID. Deliberately no CustomUserMessage…:
 * the client receives the same generic response as for a wrong password.
 */
final class AdminMisconfigured extends AccountStatusException
{
    public function getMessageKey(): string
    {
        return 'Admin is misconfigured.';
    }
}
