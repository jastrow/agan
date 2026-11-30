<?php

declare(strict_types=1);

namespace App\Tests\Support\Helper;

use Codeception\Module;

/**
 * Liest Mails über die Mailpit-REST-API (Basic-Auth). Mailpit wird mit dev geteilt,
 * Tests nutzen daher je Test eine eindeutige Empfängeradresse.
 */
final class Mailpit extends Module
{
    private const string LINK_PATTERN = '~https?://[^\s"<>]+/registrierung/bestaetigen\?[^\s"<>]+~';

    /** @var list<string> */
    protected array $requiredFields = ['url', 'username', 'password'];

    /**
     * Wartet auf eine Mail an den Empfänger und liefert den Bestätigungslink.
     */
    public function grabBestaetigungsLinkFor(string $empfaenger, int $timeoutSekunden = 10): string
    {
        $ende = microtime(true) + $timeoutSekunden;
        do {
            $suche = $this->abrufen('/api/v1/search?query=' . rawurlencode('to:' . $empfaenger));
            $nachrichten = $suche['messages'] ?? [];
            if (\is_array($nachrichten) && [] !== $nachrichten) {
                $erste = $nachrichten[0];
                $id = \is_array($erste) && \is_string($erste['ID'] ?? null) ? $erste['ID'] : null;
                if (null !== $id) {
                    $nachricht = $this->abrufen('/api/v1/message/' . rawurlencode($id));
                    $text = \is_string($nachricht['Text'] ?? null) ? $nachricht['Text'] : '';
                    if (1 === preg_match(self::LINK_PATTERN, $text, $treffer)) {
                        return html_entity_decode($treffer[0]);
                    }
                    $this->fail('Kein Bestätigungslink in der Mail an ' . $empfaenger);
                }
            }
            usleep(250_000);
        } while (microtime(true) < $ende);

        $this->fail('Keine Mail an ' . $empfaenger . ' in Mailpit eingegangen.');
    }

    /**
     * @return array<string, mixed>
     */
    private function abrufen(string $pfad): array
    {
        $kontext = stream_context_create(['http' => [
            'header' => 'Authorization: Basic ' . base64_encode(
                (string) $this->_getConfig('username') . ':' . (string) $this->_getConfig('password'),
            ),
            'timeout' => 5,
            'ignore_errors' => true,
        ]]);
        $antwort = @file_get_contents(rtrim((string) $this->_getConfig('url'), '/') . $pfad, false, $kontext);
        if (false === $antwort) {
            $this->fail('Mailpit nicht erreichbar: ' . $pfad);
        }
        $daten = json_decode($antwort, true);
        if (!\is_array($daten)) {
            $this->fail('Unerwartete Mailpit-Antwort: ' . $pfad);
        }

        /** @var array<string, mixed> $daten */
        return $daten;
    }
}
