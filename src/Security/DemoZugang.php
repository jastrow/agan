<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Öffentlich bekannte Demo-Zugänge (`.env.dev`, Migrationen Version20261129170000/Version20261130120000);
 * außerhalb `dev` im Login gesperrt.
 */
final class DemoZugang
{
    public const string ADMIN_PASSWORD_HASH = '$2y$13$3MpRE87i7L71DbsOgzgPCeHsO1ydOswCybIZvuyvtabvfwtxVvbEq';

    public const array CUSTOMER_IDS = [
        '019ad000-0000-7000-8000-000000000901',
        '019ad000-0000-7000-8000-000000000902',
    ];

    private function __construct()
    {
    }
}
