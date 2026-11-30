<?php

declare(strict_types=1);

namespace App\Customer;

/**
 * Wandelt einen bereits validierten Geburtstag (`Y-m-d`) in ein Datum ohne Uhrzeit.
 */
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
