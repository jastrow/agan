<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

enum WarenkorbMeldung
{
    case Hinzugefuegt;
    case BereitsVorhanden;
    case NichtVerfuegbar;
    case Voll;
    case Entfernt;
    case NichtImWarenkorb;
    case Geleert;
    case Getauscht;
    case FremdeVersion;
    case TauschenVoll;
    case Gesperrt;

    /** Bootstrap-Alert-Typ, zugleich Flash-Typ. */
    public function typ(): string
    {
        return match ($this) {
            self::Hinzugefuegt, self::Entfernt, self::Geleert, self::Getauscht => 'success',
            self::BereitsVorhanden => 'info',
            self::NichtVerfuegbar, self::Voll, self::NichtImWarenkorb, self::TauschenVoll, self::Gesperrt => 'warning',
            self::FremdeVersion => 'danger',
        };
    }

    public function text(): string
    {
        return match ($this) {
            self::Hinzugefuegt => 'Die Ware liegt jetzt im Warenkorb.',
            self::BereitsVorhanden => 'Die Ware liegt bereits im Warenkorb.',
            self::NichtVerfuegbar => 'Die Ware ist nicht mehr verfügbar.',
            self::Voll => 'Der Warenkorb ist voll (maximal 50 Positionen).',
            self::Entfernt => 'Die Ware wurde aus dem Warenkorb entfernt.',
            self::NichtImWarenkorb => 'Die Ware liegt nicht im Warenkorb.',
            self::Geleert => 'Der Warenkorb wurde geleert.',
            self::Getauscht => 'Die Ware wurde getauscht.',
            self::FremdeVersion => 'Getauscht werden kann nur gegen eine Variante derselben Version.',
            self::TauschenVoll => 'Der Warenkorb ist voll. Zum Tauschen zuerst eine Position entfernen.',
            self::Gesperrt => 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.',
        };
    }
}
