<?php

declare(strict_types=1);

namespace App\Ware;

enum Zustand: string
{
    case Neu = 'neu';
    case SehrGut = 'sehr_gut';
    case Gut = 'gut';
    case Akzeptabel = 'akzeptabel';
    case Defekt = 'defekt';

    public function label(): string
    {
        return match ($this) {
            self::Neu => 'Neu',
            self::SehrGut => 'Sehr gut',
            self::Gut => 'Gut',
            self::Akzeptabel => 'Akzeptabel',
            self::Defekt => 'Defekt',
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
