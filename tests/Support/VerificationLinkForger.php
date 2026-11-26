<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\UriSigner;

/**
 * Erzeugt gezielt veränderte, aber korrekt signierte Bestätigungslinks.
 *
 * verify-email-bundle prüft Ablauf und Token mit `time()` bzw. HMAC über `kernel.secret`
 * (UriSigner mit Parameter `signature`, Token = base64(hmac_sha256(json_encode([id, email])))).
 * Ein selbst signierter Link mit verändertem `expires` oder `token` erreicht damit die Prüfung
 * hinter der Signatur, ohne die Systemzeit zu manipulieren.
 */
final readonly class VerificationLinkForger
{
    private const string SIGNATURE_PARAMETER = 'signature';
    private const string VERIFICATION_URL = 'http://localhost/registrierung/bestaetigen';

    public function __construct(private string $secret)
    {
    }

    /**
     * @param array<string, string> $linkParameters Query-Parameter eines echten Links
     * @param array<string, string> $overrides      zu ersetzende Parameter (ohne `signature`)
     *
     * @return array<string, string> Parameter inkl. neu berechneter, gültiger `signature`
     */
    public function resign(array $linkParameters, array $overrides): array
    {
        $unsignedParameters = [...$linkParameters, ...$overrides];
        unset($unsignedParameters[self::SIGNATURE_PARAMETER]);

        $signer = new UriSigner($this->secret, self::SIGNATURE_PARAMETER);
        $signedUrl = $signer->sign(self::VERIFICATION_URL . '?' . http_build_query($unsignedParameters));

        $query = parse_url($signedUrl, PHP_URL_QUERY);
        parse_str(\is_string($query) ? $query : '', $signedParameters);

        /** @var array<string, string> $signedParameters */
        return $signedParameters;
    }

    public function tokenFor(string $customerId, string $email): string
    {
        return base64_encode(hash_hmac('sha256', (string) json_encode([$customerId, $email]), $this->secret, true));
    }
}
