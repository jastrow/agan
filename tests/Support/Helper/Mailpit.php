<?php

declare(strict_types=1);

namespace App\Tests\Support\Helper;

use Codeception\Module;

/**
 * Reads mails via the Mailpit REST API (basic auth). Mailpit is shared with dev,
 * so tests use a unique recipient address per test.
 */
final class Mailpit extends Module
{
    private const string LINK_PATTERN = '~https?://[^\s"<>]+/registrierung/bestaetigen\?[^\s"<>]+~';

    /** @var list<string> */
    protected array $requiredFields = ['url', 'username', 'password'];

    /** Waits for a mail to the recipient and returns the confirmation link. */
    public function grabVerificationLinkFor(string $recipient, int $timeoutSeconds = 10): string
    {
        $end = microtime(true) + $timeoutSeconds;
        do {
            $search = $this->fetch('/api/v1/search?query=' . rawurlencode('to:' . $recipient));
            $messages = $search['messages'] ?? [];
            if (\is_array($messages) && [] !== $messages) {
                $first = $messages[0];
                $id = \is_array($first) && \is_string($first['ID'] ?? null) ? $first['ID'] : null;
                if (null !== $id) {
                    $message = $this->fetch('/api/v1/message/' . rawurlencode($id));
                    $text = \is_string($message['Text'] ?? null) ? $message['Text'] : '';
                    if (1 === preg_match(self::LINK_PATTERN, $text, $hits)) {
                        return html_entity_decode($hits[0]);
                    }
                    $this->fail('Kein Bestätigungslink in der Mail an ' . $recipient);
                }
            }
            usleep(250_000);
        } while (microtime(true) < $end);

        $this->fail('Keine Mail an ' . $recipient . ' in Mailpit eingegangen.');
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $path): array
    {
        $context = stream_context_create(['http' => [
            'header' => 'Authorization: Basic ' . base64_encode(
                (string) $this->_getConfig('username') . ':' . (string) $this->_getConfig('password'),
            ),
            'timeout' => 5,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents(rtrim((string) $this->_getConfig('url'), '/') . $path, false, $context);
        if (false === $response) {
            $this->fail('Mailpit nicht erreichbar: ' . $path);
        }
        $data = json_decode($response, true);
        if (!\is_array($data)) {
            $this->fail('Unerwartete Mailpit-Antwort: ' . $path);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
