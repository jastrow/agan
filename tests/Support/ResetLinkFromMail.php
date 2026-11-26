<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Liest den Reset-Link und den Reset-Token aus dem Text einer Passwort-zurücksetzen-Mail.
 */
final class ResetLinkFromMail
{
    private const string LINK_PATTERN = '~https?://\S+/passwort-zuruecksetzen\?\S+~';

    public static function url(?RawMessage $message): string
    {
        if (!$message instanceof Email) {
            throw new \UnexpectedValueException('Keine E-Mail-Nachricht vorhanden.');
        }

        $textBody = $message->getTextBody();
        if (!\is_string($textBody) || preg_match(self::LINK_PATTERN, $textBody, $matches) !== 1) {
            throw new \UnexpectedValueException('Kein Reset-Link im Mailtext gefunden.');
        }

        return $matches[0];
    }

    public static function token(?RawMessage $message): string
    {
        $query = parse_url(self::url($message), PHP_URL_QUERY);
        parse_str(\is_string($query) ? $query : '', $parameters);

        $token = $parameters['token'] ?? null;
        if (!\is_string($token) || $token === '') {
            throw new \UnexpectedValueException('Reset-Link enthält keinen Query-Parameter token.');
        }

        return $token;
    }
}
