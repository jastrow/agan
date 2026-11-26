<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Regeln für ein neu gewähltes Passwort (Registrierung, Passwort ändern, Passwort zurücksetzen).
 * Sequentially: je Feld nur die erste verletzte Regel, damit die Meldung eindeutig bleibt.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class NewPassword extends Compound
{
    public const int MIN_LENGTH = 12;
    public const int MAX_LENGTH = 4096;

    /**
     * @param array<string, mixed> $options
     *
     * @return list<Assert\Sequentially>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Sequentially([
                new Assert\NotBlank(message: 'Passwort fehlt'),
                new Assert\Length(
                    min: self::MIN_LENGTH,
                    max: self::MAX_LENGTH,
                    minMessage: 'Passwort muss mindestens {{ limit }} Zeichen lang sein',
                    maxMessage: 'Passwort darf höchstens {{ limit }} Zeichen lang sein',
                ),
                new Assert\PasswordStrength(
                    minScore: Assert\PasswordStrength::STRENGTH_MEDIUM,
                    message: 'Passwort ist zu schwach',
                ),
            ]),
        ];
    }
}
