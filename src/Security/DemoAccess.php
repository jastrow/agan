<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Publicly known demo logins (`.env.dev`, migrations Version20261203000925/Version20261203000926);
 * disabled for login outside `dev`.
 */
final class DemoAccess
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
