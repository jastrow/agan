<?php

declare(strict_types=1);

namespace App\Customer;

enum Salutation: string
{
    case Herr = 'herr';
    case Frau = 'frau';
    case Divers = 'divers';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(callback: static fn (self $salutation): string => $salutation->value, array: self::cases());
    }

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Herr => 'Herr',
            self::Frau => 'Frau',
            self::Divers => 'Divers',
        };
    }
}
