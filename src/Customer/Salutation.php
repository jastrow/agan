<?php

declare(strict_types=1);

namespace App\Customer;

enum Salutation: string
{
    case Mr = 'herr';
    case Ms = 'frau';
    case Diverse = 'divers';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(callback: static fn (self $salutation): string => $salutation->value, array: self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Mr => 'Herr',
            self::Ms => 'Frau',
            self::Diverse => 'Divers',
        };
    }
}
