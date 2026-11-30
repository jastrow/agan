<?php

declare(strict_types=1);

namespace App\Ware;

enum EigenschaftDatentyp: string
{
    case Text = 'text';
    case Ganzzahl = 'ganzzahl';

    public const int GANZZAHL_MIN = -2147483648;
    public const int GANZZAHL_MAX = 2147483647;

    public function passt(int|string $wert): bool
    {
        return match ($this) {
            self::Ganzzahl => \is_int($wert),
            self::Text => \is_string($wert),
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(array: self::cases(), column_key: 'value');
    }
}
