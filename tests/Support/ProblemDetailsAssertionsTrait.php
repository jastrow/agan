<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Prüft Fehlerantworten im Format RFC 9457 (application/problem+json).
 */
trait ProblemDetailsAssertionsTrait
{
    /**
     * @return array<string, mixed>
     */
    private function assertProblem(KernelBrowser $client, int $expectedStatus, string $expectedType): array
    {
        self::assertResponseStatusCodeSame($expectedStatus);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');

        $problem = $this->decodeJsonResponse($client);
        self::assertSame($expectedType, $problem['type'] ?? null);
        self::assertIsString($problem['title'] ?? null);
        self::assertSame($expectedStatus, $problem['status'] ?? null);

        return $problem;
    }

    /**
     * Prüft eine 422-Antwort `validation-failed` mit Feldfehler für `$expectedField`.
     *
     * @return array<string, list<string>> Meldungen je Feld
     */
    private function assertValidationProblemForField(KernelBrowser $client, string $expectedField): array
    {
        $problem = $this->assertProblem($client, 422, '/problems/validation-failed');
        self::assertIsArray($problem['violations'] ?? null);

        $messagesByField = [];
        foreach ($problem['violations'] as $violation) {
            self::assertIsArray($violation);
            self::assertIsString($violation['field'] ?? null);
            self::assertIsString($violation['message'] ?? null);
            $messagesByField[$violation['field']][] = $violation['message'];
        }

        self::assertArrayHasKey($expectedField, $messagesByField, 'Feldfehler fehlt in violations: ' . $expectedField);

        return $messagesByField;
    }

    /**
     * Prüft den Header `Retry-After` als ganze Sekunden (RFC 9110, delay-seconds), höchstens ein Limit-Intervall.
     */
    private function assertRetryAfterSeconds(KernelBrowser $client, int $limitIntervalSeconds): void
    {
        // Fenstergrenzen liegen auf Bruchteilen von Sekunden; das Aufrunden auf ganze Sekunden ergibt bis zu +1.
        $maxSeconds = $limitIntervalSeconds + 1;
        $retryAfter = $client->getResponse()->headers->get('Retry-After');
        self::assertNotNull($retryAfter, 'Header Retry-After fehlt.');
        self::assertMatchesRegularExpression('/^\d+$/', $retryAfter, 'Retry-After ist keine Sekundenangabe.');

        $seconds = (int) $retryAfter;
        self::assertGreaterThan(0, $seconds);
        self::assertLessThanOrEqual($maxSeconds, $seconds);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonResponse(KernelBrowser $client): array
    {
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
