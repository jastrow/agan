<?php

declare(strict_types=1);

namespace App\Web\Customer;

use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;
use Symfony\Component\Validator\Constraints as Assert;

/** Form data "delete account": current password (messages as in `ChangePasswordRequest`) and confirmation. */
final class DeleteAccountFormData
{
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Aktuelles Passwort fehlt'),
        new SecurityAssert\UserPassword(message: 'Aktuelles Passwort ist falsch'),
    ])]
    public ?string $currentPassword = null;

    #[Assert\IsTrue(message: 'Bitte bestätige, dass du dein Konto löschen willst.')]
    public bool $confirmed = false;
}
