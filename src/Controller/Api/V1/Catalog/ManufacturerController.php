<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Catalog;

use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\ReferenceResponse;
use App\Api\V1\Response\PageResponse;
use App\Api\V1\SerializerGroups;
use App\Repository\ManufacturerRepository;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Katalog')]
#[Route(path: '/api/v1/manufacturers', name: 'api_v1_catalog_manufacturers_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGroups::CATALOG]])]
final readonly class ManufacturerController
{
    public function __construct(
        private ManufacturerRepository $repository,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[PageResponseSchema(
        itemClass: ReferenceResponse::class,
        description: 'Hersteller-Seite',
        groups: [SerializerGroups::CATALOG],
    )]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: 'Ungültige Pagination')]
    public function list(#[MapQueryString] PaginationQuery $pagination = new PaginationQuery()): PageResponse
    {
        return PageResponse::fromResultPage(
            resultPage: $this->repository->findPage(
                page: $pagination->page,
                limit: $pagination->limit,
                deleted: false,
            ),
            pagination: $pagination,
            mapper: ReferenceResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Hersteller',
        content: new OA\JsonContent(
            ref: new Model(type: ReferenceResponse::class, groups: [SerializerGroups::CATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt oder gelöscht')]
    public function show(Uuid $id): ReferenceResponse
    {
        return ReferenceResponse::fromEntity($this->repository->findActive($id) ?? throw new NotFoundHttpException());
    }
}
