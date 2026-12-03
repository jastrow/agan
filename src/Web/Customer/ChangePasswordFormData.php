<?php

declare(strict_types=1);

namespace App\Web\Customer;

use App\Validator\NewPassword;
use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;
use Symfony\Component\Validator\Constraints as Assert;

/** Form data "change password", rules and messages as in `ChangePasswordRequest`. */
final class ChangePasswordFormData
{
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Aktuelles Passwort fehlt'),
        new SecurityAssert\UserPassword(message: 'Aktuelles Passwort ist falsch'),
    ])]
    public ?string $currentPassword = null;

    #[NewPassword]
    public ?string $newPassword = null;
}
