<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class AdultValidator extends ConstraintValidator
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Adult) {
            throw new UnexpectedTypeException(value: $constraint, expectedType: Adult::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedValueException(value: $value, expectedType: 'string');
        }

        $today = $this->clock->now()->setTime(hour: 0, minute: 0);
        $birthday = \DateTimeImmutable::createFromFormat(
            format: '!Y-m-d',
            datetime: $value,
            timezone: $today->getTimezone(),
        );
        if ($birthday === false || $birthday->format('Y-m-d') !== $value) {
            return;
        }

        if ($birthday > $today) {
            $this->context->buildViolation($constraint->futureMessage)->addViolation();

            return;
        }

        if ($birthday->modify(\sprintf('+%d years', Adult::MINIMUM_AGE)) > $today) {
            $this->context->buildViolation($constraint->underageMessage)->addViolation();
        }
    }
}
