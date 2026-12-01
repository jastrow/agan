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
 * Formulardaten „Profil ändern“ (ohne E-Mail und Passwort; veränderbar, da vom Form-Component befüllt).
 * Regeln und Meldungen entsprechen `UpdateProfileRequest`.
 */
final class ProfilFormular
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

    public static function ausCustomer(Customer $customer): self
    {
        $formular = new self();
        $formular->salutation = $customer->getSalutation();
        $formular->firstName = $customer->getFirstName();
        $formular->lastName = $customer->getLastName();
        $formular->birthday = $customer->getBirthday()->format('Y-m-d');

        return $formular;
    }

    /**
     * Nur nach erfolgreicher Validierung aufrufen.
     */
    public function zuEingabe(): ProfileChange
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
