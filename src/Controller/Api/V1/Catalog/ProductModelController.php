<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Catalog;

use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\Catalog\ProductModelCatalogQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Catalog\CatalogProductModelResponse;
use App\Api\V1\Response\PageResponse;
use App\Api\V1\SerializerGroups;
use App\Repository\ProductModelRepository;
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
#[Route(path: '/api/v1/product-models', name: 'api_v1_catalog_product_models_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGroups::CATALOG]])]
final readonly class ProductModelController
{
    public function __construct(
        private ProductModelRepository $repository,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Parameter(
        name: 'manufacturer',
        description: 'Filter auf Hersteller-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'productType',
        description: 'Filter auf Warentyp-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[PageResponseSchema(
        itemClass: CatalogProductModelResponse::class,
        description: 'Modell-Seite',
        groups: [SerializerGroups::CATALOG],
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ProductModelCatalogQuery $filter = new ProductModelCatalogQuery(),
    ): PageResponse {
        return PageResponse::fromResultPage(
            resultPage: $this->repository->findCatalogPage(
                page: $pagination->page,
                limit: $pagination->limit,
                manufacturer: $filter->manufacturerId(),
                productType: $filter->productTypeId(),
            ),
            pagination: $pagination,
            mapper: CatalogProductModelResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Modell',
        content: new OA\JsonContent(
            ref: new Model(type: CatalogProductModelResponse::class, groups: [SerializerGroups::CATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Modell unbekannt oder gelöscht')]
    public function show(Uuid $id): CatalogProductModelResponse
    {
        return CatalogProductModelResponse::fromEntity(
            $this->repository->findActive($id) ?? throw new NotFoundHttpException(),
        );
    }
}
