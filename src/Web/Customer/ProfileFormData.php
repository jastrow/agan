<?php

declare(strict_types=1);

namespace App\Web\Customer;

use App\Customer\BirthdayParser;
use App\Customer\ProfileChange;
use App\Customer\Salutation;
use App\Entity\Customer;
use App\Validator\Adult;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Form data "change profile" (without email and password; mutable because it is filled by the Form component).
 * Rules and messages correspond to `UpdateProfileRequest`.
 */
final class ProfileFormData
{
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

    public static function fromCustomer(Customer $customer): self
    {
        $formData = new self();
        $formData->salutation = $customer->getSalutation();
        $formData->firstName = $customer->getFirstName();
        $formData->lastName = $customer->getLastName();
        $formData->birthday = $customer->getBirthday()->format('Y-m-d');

        return $formData;
    }

    /** Call only after successful validation. */
    public function toInput(): ProfileChange
    {
        \assert($this->salutation !== null && $this->firstName !== null && $this->lastName !== null
            && $this->birthday !== null);

        return new ProfileChange(
            salutation: $this->salutation,
            firstName: $this->firstName,
            lastName: $this->lastName,
            birthday: BirthdayParser::parse($this->birthday),
        );
    }
}
