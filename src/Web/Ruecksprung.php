<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\HttpFoundation\Request;

/**
 * Rücksprungziel nach einer Aktion: der Referer, aber nur bei gleicher Origin (kein offener Redirect).
 */
final class Ruecksprung
{
    public static function ziel(Request $request, string $fallback): string
    {
        $referer = $request->headers->get('Referer');
        if ($referer === null || $referer === '') {
            return $fallback;
        }

        $origin = $request->getSchemeAndHttpHost();
        if ($referer === $origin || str_starts_with(haystack: $referer, needle: $origin . '/')) {
            return $referer;
        }

        return $fallback;
    }
}
