<?php

declare(strict_types=1);

namespace App\Api\V1;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;

/** Builds API responses that `#[Serialize]` does not cover: status depending on the result, 201 with Location, 204. */
final readonly class ApiResponder
{
    public function __construct(
        private SerializerInterface $serializer,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /** @param list<string> $groups Serializer groups; empty = all properties */
    public function json(object $body, int $status = Response::HTTP_OK, array $groups = []): JsonResponse
    {
        $context = $groups === [] ? [] : [AbstractNormalizer::GROUPS => $groups];

        return JsonResponse::fromJsonString(
            data: $this->serializer->serialize(data: $body, format: 'json', context: $context),
            status: $status,
        );
    }

    /** @param list<string> $groups Serializer groups; empty = all properties */
    public function created(object $body, string $showRoute, Uuid $id, array $groups = []): JsonResponse
    {
        $response = $this->json(body: $body, status: Response::HTTP_CREATED, groups: $groups);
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
