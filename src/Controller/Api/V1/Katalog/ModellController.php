<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Katalog;

use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\Request\Katalog\ModellKatalogQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Katalog\KatalogModellResponse;
use App\Api\V1\Response\SeitenResponse;
use App\Api\V1\SerializerGruppen;
use App\Repository\ModellRepository;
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
#[Route(path: '/api/v1/modelle', name: 'api_v1_katalog_modelle_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGruppen::KATALOG]])]
final readonly class ModellController
{
    public function __construct(
        private ModellRepository $repository,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Parameter(
        name: 'hersteller',
        description: 'Filter auf Hersteller-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'warentyp',
        description: 'Filter auf Warentyp-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[SeitenAntwort(
        itemClass: KatalogModellResponse::class,
        description: 'Modell-Seite',
        groups: [SerializerGruppen::KATALOG],
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ModellKatalogQuery $filter = new ModellKatalogQuery(),
    ): SeitenResponse {
        return SeitenResponse::aus(
            seite: $this->repository->findeKatalogSeite(
                page: $pagination->page,
                limit: $pagination->limit,
                hersteller: $filter->herstellerId(),
                warentyp: $filter->warentypId(),
            ),
            pagination: $pagination,
            mapper: KatalogModellResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Modell',
        content: new OA\JsonContent(
            ref: new Model(type: KatalogModellResponse::class, groups: [SerializerGruppen::KATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Modell unbekannt oder gelöscht')]
    public function show(Uuid $id): KatalogModellResponse
    {
        return KatalogModellResponse::fromEntity(
            $this->repository->findAktiv($id) ?? throw new NotFoundHttpException(),
        );
    }
}
