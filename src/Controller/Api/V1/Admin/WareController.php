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
use App\Entity\Ware;
use App\Repository\WareRepository;
use App\Ware\Pflege\WarePflege;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Admin')]
#[Security(name: 'Bearer')]
#[Route('/api/v1/admin/waren', name: 'api_v1_admin_waren_')]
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

    #[Route('', name: 'list', methods: ['GET'])]
    #[SeitenAntwort(WareResponse::class, 'Waren-Seite, neueste zuerst')]
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(Response::HTTP_UNPROCESSABLE_ENTITY, 'Ungültige Pagination oder ungültiger Filter')]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] WarenListFilterQuery $filter = new WarenListFilterQuery(),
    ): Response {
        $jetzt = $this->jetzt();

        return $this->responder->seite(
            $this->repository->findeSeite($pagination->page, $pagination->limit, $filter->geloescht, $filter->verkauft),
            $pagination,
            static fn (Ware $ware): WareResponse => WareResponse::fromEntity($ware, $jetzt),
        );
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Ware, auch wenn gelöscht oder verkauft',
        content: new OA\JsonContent(ref: new Model(type: WareResponse::class)),
    )]
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Ware unbekannt')]
    public function show(Uuid $id): Response
    {
        $ware = $this->repository->findMitDetails($id) ?? throw new NotFoundHttpException();

        return $this->responder->json(WareResponse::fromEntity($ware, $this->jetzt()));
    }

    #[Route('', name: 'create', methods: ['POST'])]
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
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(Response::HTTP_UNPROCESSABLE_ENTITY, self::INVALID_BODY)]
    public function create(
        #[MapAdminPayload(validationGroups: ['Default', WareRequest::GRUPPE_ANLEGEN])] WareRequest $request,
    ): Response {
        $ware = $this->pflege->anlegen($request->zuEingabe());

        return $this->responder->created(
            WareResponse::fromEntity($ware, $this->jetzt()),
            'api_v1_admin_waren_show',
            $ware->getId(),
        );
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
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
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Ware unbekannt oder gelöscht')]
    #[ProblemResponse(Response::HTTP_CONFLICT, self::CONFLICT)]
    #[ProblemResponse(Response::HTTP_UNPROCESSABLE_ENTITY, self::INVALID_BODY . ' oder revision fehlt')]
    public function update(
        Uuid $id,
        #[MapAdminPayload(validationGroups: ['Default', WareRequest::GRUPPE_AENDERN])] WareRequest $request,
    ): Response {
        $ware = $this->findenAktiv($id);
        $this->pflege->aendern(
            $ware,
            $request->zuEingabe(),
            $request->revision ?? throw new \LogicException('revision durch Validierungsgruppe aendern garantiert'),
        );

        return $this->responder->json(WareResponse::fromEntity($ware, $this->jetzt()));
    }

    #[Route('/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Ware unbekannt oder bereits gelöscht')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Ware verkauft (type /problems/ware-verkauft) '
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
