<?php

declare(strict_types=1);

namespace App\Web\Customer;

use App\Customer\ProfileChange;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulardaten „E-Mail ändern“ (veränderbar, da vom Form-Component befüllt).
 */
final class EmailAendernFormular
{
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'E-Mail fehlt', normalizer: 'trim'),
        new Assert\Length(max: 254, maxMessage: 'E-Mail darf höchstens {{ limit }} Zeichen lang sein'),
        new Assert\Email(message: 'E-Mail ungültig', normalizer: 'trim'),
    ])]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Aktuelles Passwort fehlt')]
    public ?string $currentPassword = null;

    /**
     * Nur nach erfolgreicher Validierung aufrufen.
     */
    public function zuEingabe(): ProfileChange
    {
        \assert($this->email !== null && $this->currentPassword !== null);

        return new ProfileChange(email: $this->email, currentPassword: $this->currentPassword);
    }
}
