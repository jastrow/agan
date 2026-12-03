<?php

declare(strict_types=1);

namespace App\Web\Customer;

/** Checks the redirect target after login (`?target=`): only relative paths of the own application (no open redirect). */
final class LoginTarget
{
    private const array EXCLUDED_PATHS = ['/login', '/logout'];

    private function __construct()
    {
    }

    public static function validate(?string $target): ?string
    {
        if (null === $target || '' === $target || '/' !== $target[0]) {
            return null;
        }

        if (str_starts_with(haystack: $target, needle: '//') || str_contains(haystack: $target, needle: '\\')) {
            return null;
        }

        if (1 === preg_match(pattern: '/[\x00-\x1f\x7f]/', subject: $target)) {
            return null;
        }

        $path = rtrim(string: (string) parse_url(url: $target, component: \PHP_URL_PATH), characters: '/');
        if (\in_array(needle: $path, haystack: self::EXCLUDED_PATHS, strict: true)) {
            return null;
        }

        return $target;
    }
}
