<?php

declare(strict_types=1);

namespace App\Api\OpenApi;

/**
 * Marks a request DTO for partial updates: no field is required in the OpenAPI schema.
 *
 * Needed because NelmioApiDoc reports every non-nullable property without a default as required; with PATCH
 * fields that are not sent deliberately stay uninitialized (see AllPropertiesOptionalProcessor).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AllPropertiesOptional
{
}
