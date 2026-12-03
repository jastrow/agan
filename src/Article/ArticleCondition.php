<?php

declare(strict_types=1);

namespace App\Article;

enum ArticleCondition: string
{
    case New = 'new';
    case VeryGood = 'very_good';
    case Good = 'good';
    case Acceptable = 'acceptable';
    case Defective = 'defective';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Neu',
            self::VeryGood => 'Sehr gut',
            self::Good => 'Gut',
            self::Acceptable => 'Akzeptabel',
            self::Defective => 'Defekt',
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
