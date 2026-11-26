<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Admin-Zugangsdaten der Testumgebung; der Hash dazu steht in `.env.test` (ADMIN_PASSWORD_HASH).
 */
final class AdminCredentials
{
    public const string USERNAME = 'admin';
    public const string PASSWORD = 'Admin-Test-Passwort-2026!';
}
