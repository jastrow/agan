<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\MapAdminPayload;
use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Admin\WareRequest;
use App\Api\V1\Request\Admin\WarenListFilterQuery;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\WareResponse;
use App\Api\V1\Response\SeitenResponse;
use App\Entity\Ware;
use App\Repository\WareRepository;
use App\Ware\Pflege\WarePflege;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Admin')]
#[Security(name: 'Bearer')]
#[Route(path: '/api/v1/admin/waren', name: 'api_v1_admin_waren_')]
#[Serialize]
final readonly class WareController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (type /problems/authentication-required)';
    private const string INVALID_BODY = 'Validierung fehlgeschlagen, Referenz unbekannt oder gelöscht, '
        . 'Eigenschaftswert ungültig oder unbekanntes Feld '
        . '(z. B. locked, lockedUntil, lockedBestellungId, verkauft, verkauftAm, bestellungId)';
    private const string CONFLICT = 'Revision veraltet (type /problems/revision-conflict) '
        . 'oder Ware verkauft (type /problems/ware-verkauft) '
        . 'oder Ware gesperrt und Preis geändert (type /problems/ware-gesperrt)';

    public function __construct(
        private WareRepository $repository,
        private WarePflege $pflege,
        private ApiResponder $responder,
        private ClockInterface $clock,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[SeitenAntwort(itemClass: WareResponse::class, description: 'Waren-Seite, neueste zuerst')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] WarenListFilterQuery $filter = new WarenListFilterQuery(),
    ): SeitenResponse {
        $jetzt = $this->jetzt();

        return SeitenResponse::aus(
            seite: $this->repository->findeSeite(
                page: $pagination->page,
                limit: $pagination->limit,
                geloescht: $filter->geloescht,
                verkauft: $filter->verkauft,
            ),
            pagination: $pagination,
            mapper: static fn (Ware $ware): WareResponse => WareResponse::fromEntity(ware: $ware, jetzt: $jetzt),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Ware, auch wenn gelöscht oder verkauft',
        content: new OA\JsonContent(ref: new Model(type: WareResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Ware unbekannt')]
    public function show(Uuid $id): WareResponse
    {
        $ware = $this->repository->findMitDetails($id) ?? throw new NotFoundHttpException();

        return WareResponse::fromEntity(ware: $ware, jetzt: $this->jetzt());
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: WareRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Angelegt; Header Location zeigt auf die Ware',
        content: new OA\JsonContent(ref: new Model(type: WareResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function create(
        #[MapAdminPayload(validationGroups: ['Default', WareRequest::GRUPPE_ANLEGEN])] WareRequest $request,
    ): Response {
        $ware = $this->pflege->anlegen($request->zuEingabe());

        return $this->responder->created(
            body: WareResponse::fromEntity(ware: $ware, jetzt: $this->jetzt()),
            showRoute: 'api_v1_admin_waren_show',
            id: $ware->getId(),
        );
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: WareRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Geändert; enthält die neue revision',
        content: new OA\JsonContent(ref: new Model(type: WareResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Ware unbekannt oder gelöscht')]
    #[ProblemResponse(status: Response::HTTP_CONFLICT, description: self::CONFLICT)]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: self::INVALID_BODY . ' oder revision fehlt',
    )]
    public function update(
        Uuid $id,
        #[MapAdminPayload(validationGroups: ['Default', WareRequest::GRUPPE_AENDERN])] WareRequest $request,
    ): WareResponse {
        $ware = $this->findenAktiv($id);
        $this->pflege->aendern(
            ware: $ware,
            eingabe: $request->zuEingabe(),
            revision: $request->revision ?? throw new \LogicException(
                'revision durch Validierungsgruppe aendern garantiert',
            ),
        );

        return WareResponse::fromEntity(ware: $ware, jetzt: $this->jetzt());
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Ware unbekannt oder bereits gelöscht')]
    #[ProblemResponse(status: Response::HTTP_CONFLICT, description: 'Ware verkauft (type /problems/ware-verkauft) '
        . 'oder gesperrt (type /problems/ware-gesperrt)')]
    public function delete(Uuid $id): Response
    {
        $this->pflege->loeschen($this->findenAktiv($id));

        return $this->responder->noContent();
    }

    private function findenAktiv(Uuid $id): Ware
    {
        return $this->repository->findAktivMitDetails($id) ?? throw new NotFoundHttpException();
    }

    private function jetzt(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
