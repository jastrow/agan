<?php

declare(strict_types=1);

namespace App\Web\Customer;

use App\Validator\NewPassword;

/** Form data "reset password". */
final class ResetPasswordFormData
{
    #[NewPassword]
    public ?string $password = null;
}
