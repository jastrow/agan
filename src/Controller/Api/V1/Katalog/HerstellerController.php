<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Katalog;

use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\ReferenzResponse;
use App\Api\V1\Response\SeitenResponse;
use App\Api\V1\SerializerGruppen;
use App\Repository\HerstellerRepository;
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
#[Route(path: '/api/v1/hersteller', name: 'api_v1_katalog_hersteller_')]
#[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGruppen::KATALOG]])]
final readonly class HerstellerController
{
    public function __construct(
        private HerstellerRepository $repository,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[SeitenAntwort(
        itemClass: ReferenzResponse::class,
        description: 'Hersteller-Seite',
        groups: [SerializerGruppen::KATALOG],
    )]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: 'Ungültige Pagination')]
    public function list(#[MapQueryString] PaginationQuery $pagination = new PaginationQuery()): SeitenResponse
    {
        return SeitenResponse::aus(
            seite: $this->repository->findeSeite(page: $pagination->page, limit: $pagination->limit, geloescht: false),
            pagination: $pagination,
            mapper: ReferenzResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Hersteller',
        content: new OA\JsonContent(
            ref: new Model(type: ReferenzResponse::class, groups: [SerializerGruppen::KATALOG]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt oder gelöscht')]
    public function show(Uuid $id): ReferenzResponse
    {
        return ReferenzResponse::fromEntity($this->repository->findAktiv($id) ?? throw new NotFoundHttpException());
    }
}
