<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use App\Customer\BirthdayParser;
use App\Customer\RegistrationInput;
use App\Customer\Salutation;
use App\Validator\Adult;
use App\Validator\NewPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Defaults '' statt null: fehlende Felder landen bei NotBlank und erhalten eine deutsche Feldmeldung.
 */
final readonly class RegisterCustomerRequest
{
    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'E-Mail fehlt', normalizer: 'trim'),
            new Assert\Length(max: 254, maxMessage: 'E-Mail darf höchstens {{ limit }} Zeichen lang sein'),
            new Assert\Email(message: 'E-Mail ungültig', normalizer: 'trim'),
        ])]
        public string $email = '',
        #[NewPassword]
        public string $password = '',
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Anrede fehlt'),
            new Assert\Choice(
                callback: [Salutation::class, 'values'],
                message: 'Anrede muss herr, frau oder divers sein',
            ),
        ])]
        public string $salutation = '',
        #[Assert\NotBlank(message: 'Vorname fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 255, maxMessage: 'Vorname darf höchstens {{ limit }} Zeichen lang sein')]
        public string $firstName = '',
        #[Assert\NotBlank(message: 'Nachname fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 255, maxMessage: 'Nachname darf höchstens {{ limit }} Zeichen lang sein')]
        public string $lastName = '',
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Geburtstag fehlt'),
            new Assert\Date(message: 'Geburtstag muss im Format JJJJ-MM-TT angegeben werden'),
            new Adult(),
        ])]
        public string $birthday = '',
    ) {
    }

    /**
     * Nur nach erfolgreicher Validierung aufrufen.
     */
    public function zuEingabe(): RegistrationInput
    {
        return new RegistrationInput(
            email: $this->email,
            password: $this->password,
            salutation: Salutation::from($this->salutation),
            firstName: $this->firstName,
            lastName: $this->lastName,
            birthday: BirthdayParser::parse($this->birthday),
        );
    }
}
