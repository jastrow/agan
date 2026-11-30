<?php

declare(strict_types=1);

namespace App\Api\Problem;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Baut Antworten im Format `application/problem+json` (RFC 9457).
 */
final readonly class ProblemDetailsResponseFactory
{
    private const string CONTENT_TYPE = 'application/problem+json';
    private const string GENERIC_TYPE = 'about:blank';
    /** Englisches Template des RequestPayloadValueResolver für unbekannte Felder (kein symfony/translation). */
    private const string EXTRA_ATTRIBUTE_TEMPLATE = 'This attribute was not expected.';
    private const int JSON_FLAGS = \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;

    /**
     * @param array<string, string> $headers    z. B. Retry-After bei 429
     * @param array<string, mixed>  $extensions zusätzliche Felder im Antwortkörper
     */
    public function fromProblemType(
        ProblemType $problemType,
        ?string $detail = null,
        array $headers = [],
        array $extensions = [],
    ): JsonResponse {
        return $this->create(
            type: $problemType->value,
            title: $problemType->title(),
            status: $problemType->status(),
            detail: $detail,
            extensions: $extensions,
            headers: $headers,
        );
    }

    public function fromViolations(ConstraintViolationListInterface $violations): JsonResponse
    {
        $fieldErrors = [];
        foreach ($violations as $violation) {
            $fieldErrors[] = [
                'field' => $violation->getPropertyPath(),
                'message' => $violation->getMessageTemplate() === self::EXTRA_ATTRIBUTE_TEMPLATE
                    ? 'Dieses Feld ist nicht erlaubt.'
                    : (string) $violation->getMessage(),
            ];
        }

        $problemType = ProblemType::ValidationFailed;

        return $this->create(
            type: $problemType->value,
            title: $problemType->title(),
            status: $problemType->status(),
            extensions: ['violations' => $fieldErrors],
        );
    }

    /**
     * Allgemeiner HTTP-Fehler ohne fachlichen Typ; Titel ist der Statustext.
     *
     * @param array<string, string> $headers
     */
    public function fromStatus(int $status, array $headers = []): JsonResponse
    {
        return $this->create(
            type: self::GENERIC_TYPE,
            title: Response::$statusTexts[$status] ?? 'Error',
            status: $status,
            headers: $headers,
        );
    }

    /**
     * @param array<string, mixed>  $extensions
     * @param array<string, string> $headers
     */
    private function create(
        string $type,
        string $title,
        int $status,
        ?string $detail = null,
        array $extensions = [],
        array $headers = [],
    ): JsonResponse {
        $body = ['type' => $type, 'title' => $title, 'status' => $status];
        if ($detail !== null) {
            $body['detail'] = $detail;
        }

        $response = new JsonResponse(
            data: null,
            status: $status,
            headers: [...$headers, 'Content-Type' => self::CONTENT_TYPE],
        );
        // Lesbare deutsche Meldungen und `/problems/...` ohne Escaping.
        $response->setEncodingOptions($response->getEncodingOptions() | self::JSON_FLAGS);

        return $response->setData([...$body, ...$extensions]);
    }
}
