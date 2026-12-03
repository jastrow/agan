<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\UriSigner;

/**
 * Creates deliberately altered but correctly signed confirmation links.
 *
 * verify-email-bundle checks expiry and token with `time()` and HMAC over `kernel.secret`
 * (UriSigner with parameter `signature`, token = base64(hmac_sha256(json_encode([id, email])))).
 * A self-signed link with an altered `expires` or `token` thereby reaches the check
 * behind the signature without manipulating the system time.
 */
final readonly class VerificationLinkForger
{
    private const string SIGNATURE_PARAMETER = 'signature';
    private const string VERIFICATION_URL = 'http://localhost/registrierung/bestaetigen';

    public function __construct(private string $secret)
    {
    }

    /**
     * @param array<string, string> $linkParameters query parameters of a real link
     * @param array<string, string> $overrides      parameters to replace (without `signature`)
     *
     * @return array<string, string> parameters incl. a newly computed, valid `signature`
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
