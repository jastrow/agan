<?php

declare(strict_types=1);

namespace App\Web\Customer;

/**
 * Prüft das Sprungziel nach dem Login (`?ziel=`): nur relative Pfade der eigenen Anwendung (kein offener Redirect).
 */
final class Anmeldeziel
{
    private const array AUSGESCHLOSSENE_PFADE = ['/login', '/logout'];

    private function __construct()
    {
    }

    public static function pruefen(?string $ziel): ?string
    {
        if (null === $ziel || '' === $ziel || '/' !== $ziel[0]) {
            return null;
        }

        if (str_starts_with(haystack: $ziel, needle: '//') || str_contains(haystack: $ziel, needle: '\\')) {
            return null;
        }

        if (1 === preg_match(pattern: '/[\x00-\x1f\x7f]/', subject: $ziel)) {
            return null;
        }

        $pfad = rtrim(string: (string) parse_url(url: $ziel, component: \PHP_URL_PATH), characters: '/');
        if (\in_array(needle: $pfad, haystack: self::AUSGESCHLOSSENE_PFADE, strict: true)) {
            return null;
        }

        return $ziel;
    }
}
