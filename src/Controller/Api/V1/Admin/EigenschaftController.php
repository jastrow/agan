<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\MapAdminPayload;
use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Admin\EigenschaftRequest;
use App\Api\V1\Request\Admin\ListFilterQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\EigenschaftResponse;
use App\Api\V1\Response\SeitenResponse;
use App\Entity\Eigenschaft;
use App\Repository\EigenschaftRepository;
use App\Ware\Pflege\EigenschaftPflege;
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
#[Route(path: '/api/v1/admin/eigenschaften', name: 'api_v1_admin_eigenschaften_')]
#[Serialize]
final readonly class EigenschaftController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (type /problems/authentication-required)';
    private const string INVALID_BODY = 'Validierung fehlgeschlagen, Name im Warentyp vergeben, '
        . 'Warentyp unbekannt oder gelöscht, Zuordnung geändert oder unbekanntes Feld';

    public function __construct(
        private EigenschaftRepository $repository,
        private EigenschaftPflege $pflege,
        private StammdatenPflege $stammdatenPflege,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[SeitenAntwort(itemClass: EigenschaftResponse::class, description: 'Eigenschaft-Seite')]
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
            mapper: EigenschaftResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Eigenschaft, auch wenn gelöscht',
        content: new OA\JsonContent(ref: new Model(type: EigenschaftResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Eigenschaft unbekannt')]
    public function show(Uuid $id): EigenschaftResponse
    {
        return EigenschaftResponse::fromEntity($this->finden($id));
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: EigenschaftRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Angelegt; Header Location zeigt auf den Eintrag',
        content: new OA\JsonContent(ref: new Model(type: EigenschaftResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function create(#[MapAdminPayload] EigenschaftRequest $request): Response
    {
        $eigenschaft = $this->pflege->anlegen($request);

        return $this->responder->created(
            body: EigenschaftResponse::fromEntity($eigenschaft),
            showRoute: 'api_v1_admin_eigenschaften_show',
            id: $eigenschaft->getId(),
        );
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: EigenschaftRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Geändert',
        content: new OA\JsonContent(ref: new Model(type: EigenschaftResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Eigenschaft unbekannt oder gelöscht')]
    #[ProblemResponse(
        status: Response::HTTP_CONFLICT,
        description: 'Datentyp nicht änderbar, weil Eigenschaftswerte existieren '
        . '(type /problems/eigenschaft-datentyp-gesperrt)',
    )]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function update(Uuid $id, #[MapAdminPayload] EigenschaftRequest $request): EigenschaftResponse
    {
        $eigenschaft = $this->findenAktiv($id);
        $this->pflege->aendern(eigenschaft: $eigenschaft, request: $request);

        return EigenschaftResponse::fromEntity($eigenschaft);
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Eigenschaft unbekannt oder bereits gelöscht')]
    public function delete(Uuid $id): Response
    {
        $this->stammdatenPflege->loeschen($this->findenAktiv($id));

        return $this->responder->noContent();
    }

    private function finden(Uuid $id): Eigenschaft
    {
        return $this->repository->find($id) ?? throw new NotFoundHttpException();
    }

    private function findenAktiv(Uuid $id): Eigenschaft
    {
        return $this->repository->findAktiv($id) ?? throw new NotFoundHttpException();
    }
}
