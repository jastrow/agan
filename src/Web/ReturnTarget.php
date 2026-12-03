<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\HttpFoundation\Request;

/** Return target after an action: the referer, but only with the same origin (no open redirect). */
final class ReturnTarget
{
    public static function target(Request $request, string $fallback): string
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
