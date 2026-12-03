<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Catalog;

use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\Catalog\ArticleCatalogQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Catalog\CatalogArticleResponse;
use App\Api\V1\Response\PageResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\Article;
use App\Repository\ArticleRepository;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Katalog')]
#[Route(path: '/api/v1/articles', name: 'api_v1_catalog_articles_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGroups::CATALOG]])]
final readonly class ArticleController
{
    public function __construct(
        private ArticleRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Parameter(
        name: 'productType',
        description: 'Filter auf Warentyp-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'manufacturer',
        description: 'Filter auf Hersteller-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'productModel',
        description: 'Filter auf Modell-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'productVersion',
        description: 'Filter auf Version-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[PageResponseSchema(
        itemClass: CatalogArticleResponse::class,
        description: 'Waren-Seite (nicht verkauft, nicht gelöscht)',
        groups: [SerializerGroups::CATALOG],
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination, Filter oder Sortierung',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ArticleCatalogQuery $query = new ArticleCatalogQuery(),
    ): PageResponse {
        $now = $this->now();

        return PageResponse::fromResultPage(
            resultPage: $this->repository->findCatalogPage(
                page: $pagination->page,
                limit: $pagination->limit,
                sorting: $query->sorting(),
                productType: $query->productTypeId(),
                manufacturer: $query->manufacturerId(),
                productModel: $query->productModelId(),
                productVersion: $query->productVersionId(),
            ),
            pagination: $pagination,
            mapper: static fn (Article $article): CatalogArticleResponse => CatalogArticleResponse::fromEntity(
                article: $article,
                now: $now,
            ),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Ware (auch verkauft)',
        content: new OA\JsonContent(
            ref: new Model(type: CatalogArticleResponse::class, groups: [SerializerGroups::CATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Ware unbekannt oder gelöscht')]
    public function show(Uuid $id): CatalogArticleResponse
    {
        $article = $this->repository->findActiveWithDetails($id) ?? throw new NotFoundHttpException();

        return CatalogArticleResponse::fromEntity(article: $article, now: $this->now());
    }

    private function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
