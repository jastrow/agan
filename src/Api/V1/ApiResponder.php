<?php

declare(strict_types=1);

namespace App\Api\V1;

use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\SeitenResponse;
use App\Repository\Seite;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Baut die JSON-Antworten der API (Serializer, Seiten, 201 mit Location, 204).
 */
final readonly class ApiResponder
{
    public function __construct(
        private SerializerInterface $serializer,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * @param list<string> $gruppen Serializer-Gruppen; leer = alle Properties
     */
    public function json(object $body, int $status = Response::HTTP_OK, array $gruppen = []): JsonResponse
    {
        $context = $gruppen === [] ? [] : [AbstractNormalizer::GROUPS => $gruppen];

        return JsonResponse::fromJsonString(
            data: $this->serializer->serialize(data: $body, format: 'json', context: $context),
            status: $status,
        );
    }

    /**
     * @template T of object
     *
     * @param Seite<T>          $seite
     * @param callable(T): object $mapper
     * @param list<string>        $gruppen
     */
    public function seite(
        Seite $seite,
        PaginationQuery $pagination,
        callable $mapper,
        array $gruppen = [],
    ): JsonResponse {
        return $this->json(body: new SeitenResponse(
            items: array_map(callback: $mapper, array: $seite->items),
            page: $pagination->page,
            limit: $pagination->limit,
            total: $seite->total,
        ), status: Response::HTTP_OK, gruppen: $gruppen);
    }

    public function created(object $body, string $showRoute, Uuid $id): JsonResponse
    {
        $response = $this->json(body: $body, status: Response::HTTP_CREATED);
        $response->headers->set(
            key: 'Location',
            values: $this->urlGenerator->generate(
                name: $showRoute,
                parameters: ['id' => $id->toRfc4122()],
                referenceType: UrlGeneratorInterface::ABSOLUTE_PATH,
            ),
        );

        return $response;
    }

    public function noContent(): Response
    {
        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
