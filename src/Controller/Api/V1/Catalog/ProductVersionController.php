<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Catalog;

use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\Catalog\ProductVersionCatalogQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Catalog\CatalogProductVersionResponse;
use App\Api\V1\Response\PageResponse;
use App\Api\V1\SerializerGroups;
use App\Repository\ProductVersionRepository;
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
#[Route(path: '/api/v1/product-versions', name: 'api_v1_catalog_product_versions_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGroups::CATALOG]])]
final readonly class ProductVersionController
{
    public function __construct(
        private ProductVersionRepository $repository,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Parameter(
        name: 'productModel',
        description: 'Filter auf Modell-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[PageResponseSchema(
        itemClass: CatalogProductVersionResponse::class,
        description: 'Version-Seite',
        groups: [SerializerGroups::CATALOG],
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ProductVersionCatalogQuery $filter = new ProductVersionCatalogQuery(),
    ): PageResponse {
        return PageResponse::fromResultPage(
            resultPage: $this->repository->findCatalogPage(
                page: $pagination->page,
                limit: $pagination->limit,
                productModel: $filter->productModelId(),
            ),
            pagination: $pagination,
            mapper: CatalogProductVersionResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Version',
        content: new OA\JsonContent(
            ref: new Model(type: CatalogProductVersionResponse::class, groups: [SerializerGroups::CATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Version unbekannt oder gelöscht')]
    public function show(Uuid $id): CatalogProductVersionResponse
    {
        return CatalogProductVersionResponse::fromEntity(
            $this->repository->findActive($id) ?? throw new NotFoundHttpException(),
        );
    }
}
