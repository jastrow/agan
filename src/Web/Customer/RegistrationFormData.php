<?php

declare(strict_types=1);

namespace App\Web\Customer;

use App\Customer\BirthdayParser;
use App\Customer\RegistrationInput;
use App\Customer\Salutation;
use App\Validator\Adult;
use App\Validator\NewPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Form data of the web registration (mutable because it is filled by the Form component).
 * Rules and messages correspond to `RegisterCustomerRequest`.
 */
final class RegistrationFormData
{
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'E-Mail fehlt', normalizer: 'trim'),
        new Assert\Length(max: 254, maxMessage: 'E-Mail darf höchstens {{ limit }} Zeichen lang sein'),
        new Assert\Email(message: 'E-Mail ungültig', normalizer: 'trim'),
    ])]
    public ?string $email = null;

    #[NewPassword]
    public ?string $password = null;

    #[Assert\NotNull(message: 'Anrede fehlt')]
    public ?Salutation $salutation = null;

    #[Assert\NotBlank(message: 'Vorname fehlt', normalizer: 'trim')]
    #[Assert\Length(max: 255, maxMessage: 'Vorname darf höchstens {{ limit }} Zeichen lang sein')]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Nachname fehlt', normalizer: 'trim')]
    #[Assert\Length(max: 255, maxMessage: 'Nachname darf höchstens {{ limit }} Zeichen lang sein')]
    public ?string $lastName = null;

    /** Format `Y-m-d`. */
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Geburtstag fehlt'),
        new Assert\Date(message: 'Geburtstag muss ein gültiges Datum sein'),
        new Adult(),
    ])]
    public ?string $birthday = null;

    /** Call only after successful validation. */
    public function toInput(): RegistrationInput
    {
        \assert(
            $this->email !== null && $this->password !== null && $this->salutation !== null
            && $this->firstName !== null && $this->lastName !== null && $this->birthday !== null,
        );

        return new RegistrationInput(
            email: $this->email,
            password: $this->password,
            salutation: $this->salutation,
            firstName: $this->firstName,
            lastName: $this->lastName,
            birthday: BirthdayParser::parse($this->birthday),
        );
    }
}
