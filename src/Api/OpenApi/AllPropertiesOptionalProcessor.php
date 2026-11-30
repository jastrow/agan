<?php

declare(strict_types=1);

namespace App\Api\OpenApi;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Entfernt required aus den Schemas aller mit AllPropertiesOptional markierten Klassen.
 *
 * Läuft als swagger-php-Processor nach der Schema-Erzeugung durch NelmioApiDoc.
 */
#[AutoconfigureTag('nelmio_api_doc.swagger.processor')]
final readonly class AllPropertiesOptionalProcessor
{
    public function __invoke(Analysis $analysis): void
    {
        $components = $analysis->openapi?->components;
        if (!$components instanceof OA\Components || Generator::isDefault($components->schemas)) {
            return;
        }

        foreach ($components->schemas as $schema) {
            if ($this->isMarkedAllPropertiesOptional($schema)) {
                $this->removeRequired($schema);
            }
        }
    }

    private function isMarkedAllPropertiesOptional(OA\Schema $schema): bool
    {
        $className = $schema->_context->class;
        if (!is_string($className) || !class_exists($className)) {
            return false;
        }

        return (new \ReflectionClass($className))->getAttributes(AllPropertiesOptional::class) !== [];
    }

    /**
     * Entfernen statt leeren: OpenAPI 3.0 verlangt bei required mindestens ein Element. swagger-php kennzeichnet
     * "nicht gesetzt" mit Generator::UNDEFINED, typisiert required aber als list<string>; daher per Reflection.
     */
    private function removeRequired(OA\Schema $schema): void
    {
        new \ReflectionProperty(class: OA\Schema::class, property: 'required')->setValue($schema, Generator::UNDEFINED);
    }
}
