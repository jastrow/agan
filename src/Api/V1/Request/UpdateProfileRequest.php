<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use App\Api\OpenApi\AllPropertiesOptional;
use App\Customer\BirthdayParser;
use App\Customer\ProfileChange;
use App\Customer\Salutation;
use App\Validator\Adult;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Teil-Aktualisierung des Profils (PATCH).
 *
 * Bewusst nicht readonly und ohne Defaults: Ein nicht gesendetes Feld bleibt nicht initialisiert
 * (`isset()` liefert false), ein gesendetes `null` scheitert an der Denormalisierung (string) und
 * führt zu 422. Die Constraints lassen daher null (= nicht gesendet) durch.
 */
#[AllPropertiesOptional]
#[OA\Schema(
    description: 'Alle Felder optional; nur gesendete Felder werden geändert. Ein gesendetes null führt zu 422.',
)]
final class UpdateProfileRequest
{
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'E-Mail fehlt', allowNull: true, normalizer: 'trim'),
        new Assert\Length(max: 254, maxMessage: 'E-Mail darf höchstens {{ limit }} Zeichen lang sein'),
        new Assert\Email(message: 'E-Mail ungültig', normalizer: 'trim'),
    ])]
    #[OA\Property(description: 'Neue E-Mail-Adresse; wird erst nach Bestätigung übernommen (bis dahin pendingEmail)')]
    public string $email;

    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Anrede fehlt', allowNull: true),
        new Assert\Choice(
            callback: [Salutation::class, 'values'],
            message: 'Anrede muss herr, frau oder divers sein',
        ),
    ])]
    #[OA\Property(description: 'Anrede: herr, frau oder divers')]
    public string $salutation;

    #[Assert\NotBlank(message: 'Vorname fehlt', allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255, maxMessage: 'Vorname darf höchstens {{ limit }} Zeichen lang sein')]
    #[OA\Property(description: 'Vorname')]
    public string $firstName;

    #[Assert\NotBlank(message: 'Nachname fehlt', allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255, maxMessage: 'Nachname darf höchstens {{ limit }} Zeichen lang sein')]
    #[OA\Property(description: 'Nachname')]
    public string $lastName;

    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Geburtstag fehlt', allowNull: true),
        new Assert\Date(message: 'Geburtstag muss im Format JJJJ-MM-TT angegeben werden'),
        new Adult(),
    ])]
    #[OA\Property(description: 'Geburtstag im Format JJJJ-MM-TT; Mindestalter 18 Jahre')]
    public string $birthday;

    #[OA\Property(description: 'Aktuelles Passwort; nur Pflicht bei Änderung der E-Mail-Adresse')]
    public string $currentPassword;

    /**
     * Nur nach erfolgreicher Validierung aufrufen; nicht gesendete Felder bleiben null.
     */
    public function zuEingabe(): ProfileChange
    {
        return new ProfileChange(
            email: $this->email ?? null,
            salutation: isset($this->salutation) ? Salutation::from($this->salutation) : null,
            firstName: $this->firstName ?? null,
            lastName: $this->lastName ?? null,
            birthday: isset($this->birthday) ? BirthdayParser::parse($this->birthday) : null,
            currentPassword: $this->currentPassword ?? null,
        );
    }
}
