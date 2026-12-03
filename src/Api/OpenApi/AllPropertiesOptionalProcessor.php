<?php

declare(strict_types=1);

namespace App\Api\OpenApi;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Removes required from the schemas of all classes marked with AllPropertiesOptional.
 *
 * Runs as a swagger-php processor after schema generation by NelmioApiDoc.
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
     * Remove instead of emptying: OpenAPI 3.0 requires at least one element for required. swagger-php marks
     * "not set" with Generator::UNDEFINED but types required as list<string>; hence via reflection.
     */
    private function removeRequired(OA\Schema $schema): void
    {
        new \ReflectionProperty(class: OA\Schema::class, property: 'required')->setValue($schema, Generator::UNDEFINED);
    }
}
