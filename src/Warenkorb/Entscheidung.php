<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Ware\WareVerkauft;
use App\Warenkorb\Exception\WareNichtGefunden;
use App\Warenkorb\Exception\WarenkorbVoll;

enum Entscheidung
{
    case Hinzufuegen;
    case BereitsVorhanden;
    case NichtGefunden;
    case Verkauft;
    case Limit;

    /**
     * @throws WareNichtGefunden
     * @throws WareVerkauft
     * @throws WarenkorbVoll
     */
    public function wirfFallsAbgelehnt(): void
    {
        match ($this) {
            self::Hinzufuegen, self::BereitsVorhanden => null,
            self::NichtGefunden => throw new WareNichtGefunden(),
            self::Verkauft => throw new WareVerkauft(),
            self::Limit => throw new WarenkorbVoll(),
        };
    }

    public function alsAblehnungsgrund(): ?Ablehnungsgrund
    {
        return match ($this) {
            self::Hinzufuegen, self::BereitsVorhanden => null,
            self::NichtGefunden => Ablehnungsgrund::NichtGefunden,
            self::Verkauft => Ablehnungsgrund::Verkauft,
            self::Limit => Ablehnungsgrund::Limit,
        };
    }
}
