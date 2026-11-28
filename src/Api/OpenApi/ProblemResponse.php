<?php

declare(strict_types=1);

namespace App\Api\OpenApi;

use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;

/**
 * OpenAPI-Fehlerantwort im Format application/problem+json (RFC 9457).
 * 422 verweist auf ValidationProblemDetails, alle anderen Status auf ProblemDetails;
 * Mit `$schemaRef` kann ein spezielleres Schema (z. B. mit Zusatzfeldern) gewählt werden.
 * 429 dokumentiert zusätzlich den Header Retry-After.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class ProblemResponse extends OA\Response
{
    private const string CONTENT_TYPE = 'application/problem+json';
    private const string PROBLEM_SCHEMA_REF = '#/components/schemas/ProblemDetails';
    private const string VALIDATION_PROBLEM_SCHEMA_REF = '#/components/schemas/ValidationProblemDetails';

    public function __construct(int $status, string $description, ?string $schemaRef = null)
    {
        parent::__construct(
            response: $status,
            description: $description,
            headers: $status === Response::HTTP_TOO_MANY_REQUESTS ? [self::retryAfterHeader()] : null,
            content: new OA\MediaType(
                mediaType: self::CONTENT_TYPE,
                schema: new OA\Schema(ref: $schemaRef ?? self::schemaRefFor($status)),
            ),
        );
    }

    private static function schemaRefFor(int $status): string
    {
        return $status === Response::HTTP_UNPROCESSABLE_ENTITY
            ? self::VALIDATION_PROBLEM_SCHEMA_REF
            : self::PROBLEM_SCHEMA_REF;
    }

    private static function retryAfterHeader(): OA\Header
    {
        return new OA\Header(
            header: 'Retry-After',
            description: 'Wartezeit in Sekunden bis zum nächsten erlaubten Versuch',
            schema: new OA\Schema(type: 'integer'),
        );
    }
}
