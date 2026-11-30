<?php

declare(strict_types=1);

namespace App\Web\Customer;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulardaten „Passwort vergessen“.
 */
final class PasswortVergessenFormular
{
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'E-Mail fehlt', normalizer: 'trim'),
        new Assert\Length(max: 254, maxMessage: 'E-Mail darf höchstens {{ limit }} Zeichen lang sein'),
        new Assert\Email(message: 'E-Mail ungültig', normalizer: 'trim'),
    ])]
    public ?string $email = null;
}
