<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Katalog;

use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\ReferenzResponse;
use App\Api\V1\SerializerGruppen;
use App\Repository\FarbeRepository;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Katalog')]
#[Route('/api/v1/farben', name: 'api_v1_katalog_farben_')]
final readonly class FarbeController
{
    public function __construct(
        private FarbeRepository $repository,
        private ApiResponder $responder,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[SeitenAntwort(ReferenzResponse::class, 'Farbe-Seite', groups: [SerializerGruppen::KATALOG])]
    #[ProblemResponse(Response::HTTP_UNPROCESSABLE_ENTITY, 'Ungültige Pagination')]
    public function list(#[MapQueryString] PaginationQuery $pagination = new PaginationQuery()): Response
    {
        return $this->responder->seite(
            $this->repository->findeSeite($pagination->page, $pagination->limit, false),
            $pagination,
            ReferenzResponse::fromEntity(...),
            [SerializerGruppen::KATALOG],
        );
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Farbe',
        content: new OA\JsonContent(
            ref: new Model(type: ReferenzResponse::class, groups: [SerializerGruppen::KATALOG]),
        ),
    )]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Farbe unbekannt oder gelöscht')]
    public function show(Uuid $id): Response
    {
        return $this->responder->json(
            ReferenzResponse::fromEntity($this->repository->findAktiv($id) ?? throw new NotFoundHttpException()),
            gruppen: [SerializerGruppen::KATALOG],
        );
    }
}
