<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\MapAdminPayload;
use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Admin\ListFilterQuery;
use App\Api\V1\Request\Admin\NameRequest;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\StammdatumResponse;
use App\Api\V1\Response\SeitenResponse;
use App\Entity\Hersteller;
use App\Repository\HerstellerRepository;
use App\Ware\Pflege\StammdatenPflege;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Admin')]
#[Security(name: 'Bearer')]
#[Route(path: '/api/v1/admin/hersteller', name: 'api_v1_admin_hersteller_')]
#[Serialize]
final readonly class HerstellerController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (type /problems/authentication-required)';
    private const string INVALID_BODY = 'Validierung fehlgeschlagen, Name vergeben oder unbekanntes Feld';

    public function __construct(
        private HerstellerRepository $repository,
        private StammdatenPflege $pflege,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[SeitenAntwort(itemClass: StammdatumResponse::class, description: 'Hersteller-Seite')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ListFilterQuery $filter = new ListFilterQuery(),
    ): SeitenResponse {
        return SeitenResponse::aus(
            seite: $this->repository->findeSeite(
                page: $pagination->page,
                limit: $pagination->limit,
                geloescht: $filter->geloescht,
            ),
            pagination: $pagination,
            mapper: StammdatumResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Hersteller, auch wenn gelöscht',
        content: new OA\JsonContent(ref: new Model(type: StammdatumResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt')]
    public function show(Uuid $id): StammdatumResponse
    {
        return StammdatumResponse::fromEntity($this->finden($id));
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: NameRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Angelegt; Header Location zeigt auf den Hersteller',
        content: new OA\JsonContent(ref: new Model(type: StammdatumResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function create(#[MapAdminPayload] NameRequest $request): Response
    {
        $hersteller = new Hersteller($request->name);
        $this->pflege->anlegen($hersteller);

        return $this->responder->created(
            body: StammdatumResponse::fromEntity($hersteller),
            showRoute: 'api_v1_admin_hersteller_show',
            id: $hersteller->getId(),
        );
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: NameRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Geändert',
        content: new OA\JsonContent(ref: new Model(type: StammdatumResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt oder gelöscht')]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function update(Uuid $id, #[MapAdminPayload] NameRequest $request): StammdatumResponse
    {
        $hersteller = $this->findenAktiv($id);
        $this->pflege->umbenennen(stammdatum: $hersteller, name: $request->name);

        return StammdatumResponse::fromEntity($hersteller);
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt oder bereits gelöscht')]
    public function delete(Uuid $id): Response
    {
        $this->pflege->loeschen($this->findenAktiv($id));

        return $this->responder->noContent();
    }

    private function finden(Uuid $id): Hersteller
    {
        return $this->repository->find($id) ?? throw new NotFoundHttpException();
    }

    private function findenAktiv(Uuid $id): Hersteller
    {
        return $this->repository->findAktiv($id) ?? throw new NotFoundHttpException();
    }
}
