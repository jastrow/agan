<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Birthday (string `Y-m-d`) lies in the past and yields a minimum age of 18 years.
 * Empty values and invalid formats are checked by NotBlank and Date respectively.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Adult extends Constraint
{
    public const int MINIMUM_AGE = 18;

    public string $futureMessage = 'Geburtstag muss in der Vergangenheit liegen';
    public string $underageMessage = 'Mindestalter 18 Jahre';

    /**
     * @param list<string>|null $groups
     */
    public function __construct(
        ?string $futureMessage = null,
        ?string $underageMessage = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(options: null, groups: $groups, payload: $payload);

        $this->futureMessage = $futureMessage ?? $this->futureMessage;
        $this->underageMessage = $underageMessage ?? $this->underageMessage;
    }
}
