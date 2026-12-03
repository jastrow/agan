<?php

declare(strict_types=1);

namespace App\Web\Cart;

enum CartMessage
{
    case Added;
    case AlreadyPresent;
    case Unavailable;
    case Full;
    case Removed;
    case NotInCart;
    case Cleared;
    case Swapped;
    case DifferentVersion;
    case SwapLimitReached;
    case Reserved;

    /** Bootstrap alert type, also the flash type. */
    public function type(): string
    {
        return match ($this) {
            self::Added, self::Removed, self::Cleared, self::Swapped => 'success',
            self::AlreadyPresent => 'info',
            self::Unavailable, self::Full, self::NotInCart, self::SwapLimitReached, self::Reserved => 'warning',
            self::DifferentVersion => 'danger',
        };
    }

    public function text(): string
    {
        return match ($this) {
            self::Added => 'Die Ware liegt jetzt im Warenkorb.',
            self::AlreadyPresent => 'Die Ware liegt bereits im Warenkorb.',
            self::Unavailable => 'Die Ware ist nicht mehr verfügbar.',
            self::Full => 'Der Warenkorb ist voll (maximal 50 Positionen).',
            self::Removed => 'Die Ware wurde aus dem Warenkorb entfernt.',
            self::NotInCart => 'Die Ware liegt nicht im Warenkorb.',
            self::Cleared => 'Der Warenkorb wurde geleert.',
            self::Swapped => 'Die Ware wurde getauscht.',
            self::DifferentVersion => 'Getauscht werden kann nur gegen eine Variante derselben Version.',
            self::SwapLimitReached => 'Der Warenkorb ist voll. Zum Tauschen zuerst eine Position entfernen.',
            self::Reserved => 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.',
        };
    }
}
