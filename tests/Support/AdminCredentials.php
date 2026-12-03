<?php

declare(strict_types=1);

namespace App\Tests\Support;

/** Admin credentials of the test environment; the matching hash is in `.env.test` (ADMIN_PASSWORD_HASH). */
final class AdminCredentials
{
    public const string USERNAME = 'admin';
    public const string PASSWORD = 'Admin-Test-Passwort-2026!';
}
