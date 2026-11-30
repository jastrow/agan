<?php

declare(strict_types=1);

namespace App\Ware;

enum WarenSortierung: string
{
    case EingestelltAmDesc = 'eingestelltAm_desc';
    case PreisAsc = 'preis_asc';
    case PreisDesc = 'preis_desc';

    public function label(): string
    {
        return match ($this) {
            self::EingestelltAmDesc => 'Neueste',
            self::PreisAsc => 'Preis aufsteigend',
            self::PreisDesc => 'Preis absteigend',
        };
    }

    /**
     * @return list<string>
     */
    public static function werte(): array
    {
        return array_column(array: self::cases(), column_key: 'value');
    }
}
