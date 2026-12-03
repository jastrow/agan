<?php

declare(strict_types=1);

namespace App\Article;

enum ArticleSorting: string
{
    case ListedAtDesc = 'listed_at_desc';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';

    public function label(): string
    {
        return match ($this) {
            self::ListedAtDesc => 'Neueste',
            self::PriceAsc => 'Preis aufsteigend',
            self::PriceDesc => 'Preis absteigend',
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
