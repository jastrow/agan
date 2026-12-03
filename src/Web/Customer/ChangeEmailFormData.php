<?php

declare(strict_types=1);

namespace App\Web\Customer;

use App\Customer\ProfileChange;
use Symfony\Component\Validator\Constraints as Assert;

/** Form data "change email" (mutable because it is filled by the Form component). */
final class ChangeEmailFormData
{
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'E-Mail fehlt', normalizer: 'trim'),
        new Assert\Length(max: 254, maxMessage: 'E-Mail darf höchstens {{ limit }} Zeichen lang sein'),
        new Assert\Email(message: 'E-Mail ungültig', normalizer: 'trim'),
    ])]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Aktuelles Passwort fehlt')]
    public ?string $currentPassword = null;

    /** Call only after successful validation. */
    public function toInput(): ProfileChange
    {
        \assert($this->email !== null && $this->currentPassword !== null);

        return new ProfileChange(email: $this->email, currentPassword: $this->currentPassword);
    }
}
