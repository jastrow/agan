<?php

declare(strict_types=1);

namespace App\Api\OpenApi;

/**
 * Markiert ein Request-DTO für Teil-Aktualisierungen: Im OpenAPI-Schema ist kein Feld required.
 *
 * Nötig, weil NelmioApiDoc jede nicht-nullable Property ohne Default als required ausweist; bei PATCH
 * bleiben nicht gesendete Felder aber bewusst nicht initialisiert (siehe AllPropertiesOptionalProcessor).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AllPropertiesOptional
{
}
