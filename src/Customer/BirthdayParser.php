<?php

declare(strict_types=1);

namespace App\Customer;

/** Converts an already validated birthday (`Y-m-d`) into a date without time. */
final class BirthdayParser
{
    private const string BIRTHDAY_FORMAT = '!Y-m-d';

    public static function parse(string $birthday): \DateTimeImmutable
    {
        $parsedBirthday = \DateTimeImmutable::createFromFormat(format: self::BIRTHDAY_FORMAT, datetime: $birthday);
        if ($parsedBirthday === false) {
            throw new \LogicException(\sprintf('Geburtstag "%s" wurde nicht als Datum validiert.', $birthday));
        }

        return $parsedBirthday;
    }
}
