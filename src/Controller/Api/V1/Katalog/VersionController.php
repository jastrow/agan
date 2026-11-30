<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Katalog;

use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\Request\Katalog\VersionKatalogQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Katalog\KatalogVersionResponse;
use App\Api\V1\Response\SeitenResponse;
use App\Api\V1\SerializerGruppen;
use App\Repository\VersionRepository;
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
#[Route(path: '/api/v1/versionen', name: 'api_v1_katalog_versionen_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGruppen::KATALOG]])]
final readonly class VersionController
{
    public function __construct(
        private VersionRepository $repository,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Parameter(
        name: 'modell',
        description: 'Filter auf Modell-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[SeitenAntwort(
        itemClass: KatalogVersionResponse::class,
        description: 'Version-Seite',
        groups: [SerializerGruppen::KATALOG],
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] VersionKatalogQuery $filter = new VersionKatalogQuery(),
    ): SeitenResponse {
        return SeitenResponse::aus(
            seite: $this->repository->findeKatalogSeite(
                page: $pagination->page,
                limit: $pagination->limit,
                modell: $filter->modellId(),
            ),
            pagination: $pagination,
            mapper: KatalogVersionResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Version',
        content: new OA\JsonContent(
            ref: new Model(type: KatalogVersionResponse::class, groups: [SerializerGruppen::KATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Version unbekannt oder gelöscht')]
    public function show(Uuid $id): KatalogVersionResponse
    {
        return KatalogVersionResponse::fromEntity(
            $this->repository->findAktiv($id) ?? throw new NotFoundHttpException(),
        );
    }
}
