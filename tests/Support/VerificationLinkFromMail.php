<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Liest den Bestätigungslink aus dem Text einer Bestätigungsmail.
 */
final class VerificationLinkFromMail
{
    private const string LINK_PATTERN = '~https?://\S+/registrierung/bestaetigen\?\S+~';

    public static function url(?RawMessage $message): string
    {
        if (!$message instanceof Email) {
            throw new \UnexpectedValueException('Keine E-Mail-Nachricht vorhanden.');
        }

        $textBody = $message->getTextBody();
        if (!\is_string($textBody) || preg_match(self::LINK_PATTERN, $textBody, $matches) !== 1) {
            throw new \UnexpectedValueException('Kein Bestätigungslink im Mailtext gefunden.');
        }

        return $matches[0];
    }

    /**
     * @return array<string, string>
     */
    public static function queryParameters(?RawMessage $message): array
    {
        $query = parse_url(self::url($message), PHP_URL_QUERY);
        parse_str(\is_string($query) ? $query : '', $parameters);

        /** @var array<string, string> $parameters */
        return $parameters;
    }
}
