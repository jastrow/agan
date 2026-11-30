<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Katalog;

use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\Request\Katalog\WarenKatalogQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Katalog\KatalogWareResponse;
use App\Api\V1\Response\SeitenResponse;
use App\Api\V1\SerializerGruppen;
use App\Entity\Ware;
use App\Repository\WareRepository;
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
#[Route(path: '/api/v1/waren', name: 'api_v1_katalog_waren_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGruppen::KATALOG]])]
final readonly class WareController
{
    public function __construct(
        private WareRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Parameter(
        name: 'warentyp',
        description: 'Filter auf Warentyp-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'hersteller',
        description: 'Filter auf Hersteller-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'modell',
        description: 'Filter auf Modell-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'version',
        description: 'Filter auf Version-Id',
        in: 'query',
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[SeitenAntwort(
        itemClass: KatalogWareResponse::class,
        description: 'Waren-Seite (nicht verkauft, nicht gelöscht)',
        groups: [SerializerGruppen::KATALOG],
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination, Filter oder Sortierung',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] WarenKatalogQuery $query = new WarenKatalogQuery(),
    ): SeitenResponse {
        $jetzt = $this->jetzt();

        return SeitenResponse::aus(
            seite: $this->repository->findeKatalogSeite(
                page: $pagination->page,
                limit: $pagination->limit,
                sortierung: $query->sortierung(),
                warentyp: $query->warentypId(),
                hersteller: $query->herstellerId(),
                modell: $query->modellId(),
                version: $query->versionId(),
            ),
            pagination: $pagination,
            mapper: static fn (Ware $ware): KatalogWareResponse => KatalogWareResponse::fromEntity(
                ware: $ware,
                jetzt: $jetzt,
            ),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Ware (auch verkauft)',
        content: new OA\JsonContent(
            ref: new Model(type: KatalogWareResponse::class, groups: [SerializerGruppen::KATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Ware unbekannt oder gelöscht')]
    public function show(Uuid $id): KatalogWareResponse
    {
        $ware = $this->repository->findAktivMitDetails($id) ?? throw new NotFoundHttpException();

        return KatalogWareResponse::fromEntity(ware: $ware, jetzt: $this->jetzt());
    }

    private function jetzt(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
