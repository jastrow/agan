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
     * @param class-string $itemClass
     */
    public function __construct(string $itemClass, string $description = 'Seite der Liste')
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
                        items: new OA\Items(ref: new Model(type: $itemClass)),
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
