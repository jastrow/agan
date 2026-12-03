<?php

declare(strict_types=1);

namespace App\Article;

enum ProductAttributeDataType: string
{
    case Text = 'text';
    case Integer = 'ganzzahl';

    public const int INTEGER_MIN = -2147483648;
    public const int INTEGER_MAX = 2147483647;

    public function matches(int|string $value): bool
    {
        return match ($this) {
            self::Integer => \is_int($value),
            self::Text => \is_string($value),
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
