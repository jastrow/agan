<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cross-section: every error response under /api is Problem Details (RFC 9457), regardless of
 * whether the error comes from routing, security, request mapping, validation or rate limiter.
 */
final class ProblemDetailsFormatTest extends WebTestCase
{
    use ProblemDetailsAssertionsTrait;

    private const string REGISTER_URI = '/api/v1/customers';
    private const string RESEND_URI = '/api/v1/customers/verify-email/resend';
    private const array ALLOWED_PROBLEM_MEMBERS = ['type', 'title', 'status', 'detail', 'violations'];

    /**
     * @return iterable<string, array{int, \Closure(KernelBrowser): void}>
     */
    public static function errorResponseProvider(): iterable
    {
        yield '400 broken JSON on registration' => [
            Response::HTTP_BAD_REQUEST,
            static function (KernelBrowser $client): void {
                $client->request(
                    'POST',
                    self::REGISTER_URI,
                    server: ['CONTENT_TYPE' => 'application/json'],
                    content: '{"email": kaputt',
                );
            },
        ];
        yield '401 profile without token' => [
            Response::HTTP_UNAUTHORIZED,
            static function (KernelBrowser $client): void {
                $client->request('GET', '/api/v1/me');
            },
        ];
        yield '404 unknown API route' => [
            Response::HTTP_NOT_FOUND,
            static function (KernelBrowser $client): void {
                $client->request('GET', '/api/v1/gibt-es-nicht');
            },
        ];
        yield '405 wrong method' => [
            Response::HTTP_METHOD_NOT_ALLOWED,
            static function (KernelBrowser $client): void {
                $client->request('GET', self::REGISTER_URI);
            },
        ];
        yield '415 wrong content type' => [
            Response::HTTP_UNSUPPORTED_MEDIA_TYPE,
            static function (KernelBrowser $client): void {
                $client->request(
                    'POST',
                    self::REGISTER_URI,
                    server: ['CONTENT_TYPE' => 'text/plain'],
                    content: 'email=max.muster@example.com',
                );
            },
        ];
        yield '422 validation' => [
            Response::HTTP_UNPROCESSABLE_ENTITY,
            static function (KernelBrowser $client): void {
                $client->jsonRequest('POST', self::REGISTER_URI, []);
            },
        ];
        yield '429 Rate Limit' => [
            Response::HTTP_TOO_MANY_REQUESTS,
            static function (KernelBrowser $client): void {
                // Rate limiter state lives in the kernel's ArrayAdapter; a reboot would discard it.
                $client->disableReboot();
                for ($attempt = 1; $attempt <= 4; ++$attempt) {
                    $client->jsonRequest('POST', self::RESEND_URI, ['email' => 'unbekannt@example.com']);
                }
            },
        ];
    }

    /**
     * @param \Closure(KernelBrowser): void $sendFailingRequest
     */
    #[DataProvider('errorResponseProvider')]
    public function testAllErrorResponsesUseProblemJsonWithTypeTitleStatus(
        int $expectedStatus,
        \Closure $sendFailingRequest,
    ): void {
        $client = self::createClient();

        $sendFailingRequest($client);

        self::assertResponseStatusCodeSame($expectedStatus);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');

        $problem = $this->decodeJsonResponse($client);
        self::assertIsString($problem['type'] ?? null);
        self::assertNotSame('', $problem['type']);
        self::assertIsString($problem['title'] ?? null);
        self::assertNotSame('', $problem['title']);
        self::assertSame($expectedStatus, $problem['status'] ?? null);

        $this->assertNoInternalsExposed($problem);
    }

    /**
     * @param array<string, mixed> $problem
     */
    private function assertNoInternalsExposed(array $problem): void
    {
        self::assertSame(
            [],
            array_values(array_diff(array_keys($problem), self::ALLOWED_PROBLEM_MEMBERS)),
            'Problem Details enthält unerwartete Felder (z. B. trace, class, file).',
        );

        if (!array_key_exists('detail', $problem)) {
            return;
        }

        self::assertIsString($problem['detail']);
        self::assertDoesNotMatchRegularExpression(
            '/Exception|\\\\|\.php|Syntax|Stack trace/i',
            $problem['detail'],
            'detail verrät Interna.',
        );
    }
}
