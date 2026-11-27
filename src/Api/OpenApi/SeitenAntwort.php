<?php

declare(strict_types=1);

namespace App\Api\OpenApi;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;

/**
 * OpenAPI-Antwort 200 einer paginierten Liste: `items`, `page`, `limit`, `total`.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class SeitenAntwort extends OA\Response
{
    /**
     * @param class-string      $itemClass
     * @param list<string>|null $groups    Serializer-Gruppen des Item-Schemas
     */
    public function __construct(string $itemClass, string $description = 'Seite der Liste', ?array $groups = null)
    {
        parent::__construct(
            response: Response::HTTP_OK,
            description: $description,
            content: new OA\JsonContent(
                required: ['items', 'page', 'limit', 'total'],
                properties: [
                    new OA\Property(
                        property: 'items',
                        type: 'array',
                        items: new OA\Items(ref: new Model(type: $itemClass, groups: $groups)),
                    ),
                    new OA\Property(property: 'page', type: 'integer', example: 1),
                    new OA\Property(property: 'limit', type: 'integer', example: 20),
                    new OA\Property(property: 'total', type: 'integer', example: 0),
                ],
                type: 'object',
            ),
        );
    }
}
