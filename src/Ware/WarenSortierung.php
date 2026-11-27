<?php

declare(strict_types=1);

namespace App\Ware;

enum WarenSortierung: string
{
    case EingestelltAmDesc = 'eingestelltAm_desc';
    case PreisAsc = 'preis_asc';
    case PreisDesc = 'preis_desc';

    /**
     * @return list<string>
     */
    public static function werte(): array
    {
        return array_column(self::cases(), 'value');
    }
}
