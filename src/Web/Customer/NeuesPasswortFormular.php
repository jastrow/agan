<?php

declare(strict_types=1);

namespace App\Web\Customer;

use App\Validator\NewPassword;

/**
 * Formulardaten „Passwort zurücksetzen“.
 */
final class NeuesPasswortFormular
{
    #[NewPassword]
    public ?string $password = null;
}
