<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Health\DatabaseHealthCheckInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Health')]
final readonly class HealthController
{
    public function __construct(private DatabaseHealthCheckInterface $databaseHealthCheck)
    {
    }

    #[Route(path: '/api/v1/health', name: 'api_v1_health', methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Anwendung und Datenbank erreichbar',
        content: new OA\JsonContent(example: ['status' => 'ok', 'database' => 'ok']),
    )]
    #[OA\Response(
        response: Response::HTTP_SERVICE_UNAVAILABLE,
        description: 'Datenbank nicht erreichbar',
        content: new OA\JsonContent(example: ['status' => 'error', 'database' => 'error']),
    )]
    public function __invoke(): JsonResponse
    {
        if ($this->databaseHealthCheck->isHealthy()) {
            return new JsonResponse(data: ['status' => 'ok', 'database' => 'ok'], status: Response::HTTP_OK);
        }

        return new JsonResponse(
            data: ['status' => 'error', 'database' => 'error'],
            status: Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }
}
