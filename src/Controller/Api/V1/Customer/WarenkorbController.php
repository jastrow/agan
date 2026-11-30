<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\OpenApi\SeitenAntwort;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Request\Warenkorb\PositionHinzufuegenRequest;
use App\Api\V1\Response\SeitenResponse;
use App\Api\V1\Response\Warenkorb\WarenkorbResponse;
use App\Api\V1\SerializerGruppen;
use App\Entity\Customer;
use App\Warenkorb\CustomerWarenkorb;
use App\Warenkorb\Ansicht\EigenerWarenkorb;
use App\Warenkorb\Hinzufuegeergebnis;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Warenkorb')]
#[Security(name: 'Bearer')]
#[Route(path: '/api/v1/me/warenkoerbe', name: 'api_v1_me_warenkoerbe_')]
final readonly class WarenkorbController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
        . '/problems/authentication-required)';

    private const string NICHT_GEFUNDEN = 'Warenkorb unbekannt oder gehört nicht zum angemeldeten Customer';

    public function __construct(
        private CustomerWarenkorb $warenkorb,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'Eigene Warenkörbe auflisten (höchstens einer; Query-Parameter werden ignoriert)')]
    #[SeitenAntwort(
        itemClass: WarenkorbResponse::class,
        description: 'Seite mit 0 oder 1 Warenkorb',
        groups: [SerializerGruppen::WARENKORB],
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    public function list(#[CurrentUser] Customer $customer): Response
    {
        $warenkorb = $this->warenkorb->eigener($customer);
        $pagination = new PaginationQuery();

        return $this->responder->json(
            body: new SeitenResponse(
                items: $warenkorb === null ? [] : [WarenkorbResponse::fromEigenem($warenkorb)],
                page: $pagination->page,
                limit: $pagination->limit,
                total: $warenkorb === null ? 0 : 1,
            ),
            gruppen: [SerializerGruppen::WARENKORB],
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Get(summary: 'Eigenen Warenkorb anzeigen')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Warenkorb mit Positionen, Summe (Cent) und Anzahl',
        content: new OA\JsonContent(
            ref: new Model(type: WarenkorbResponse::class, groups: [SerializerGruppen::WARENKORB]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: self::NICHT_GEFUNDEN)]
    public function show(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        return $this->antwort(
            warenkorb: $this->eigenerOder404(customer: $customer, id: $id),
            status: Response::HTTP_OK,
        );
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    #[OA\Post(summary: 'Warenkorb anlegen (idempotent, kein Body)')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Warenkorb neu angelegt; Header Location zeigt auf den Warenkorb',
        headers: [new OA\Header(header: 'Location', schema: new OA\Schema(type: 'string'))],
        content: new OA\JsonContent(
            ref: new Model(type: WarenkorbResponse::class, groups: [SerializerGruppen::WARENKORB]),
        ),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Warenkorb existierte bereits',
        content: new OA\JsonContent(
            ref: new Model(type: WarenkorbResponse::class, groups: [SerializerGruppen::WARENKORB]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    public function create(#[CurrentUser] Customer $customer): Response
    {
        $neu = $this->warenkorb->anlegen($customer);
        $warenkorb = $this->warenkorb->eigener($customer) ?? throw new NotFoundHttpException();

        if (!$neu) {
            return $this->antwort(warenkorb: $warenkorb, status: Response::HTTP_OK);
        }

        return $this->responder->created(
            body: WarenkorbResponse::fromEigenem($warenkorb),
            showRoute: 'api_v1_me_warenkoerbe_show',
            id: $warenkorb->id,
            gruppen: [SerializerGruppen::WARENKORB],
        );
    }

    #[Route(
        path: '/{id}/positionen',
        name: 'positionen_add',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    #[OA\Post(summary: 'Ware in den Warenkorb legen')]
    #[OA\RequestBody(description: 'Unbekannte Felder führen zu 422.')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Ware neu hinzugefügt; Body ist der komplette Warenkorb',
        content: new OA\JsonContent(
            ref: new Model(type: WarenkorbResponse::class, groups: [SerializerGruppen::WARENKORB]),
        ),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Ware war bereits im Warenkorb; Body ist der komplette Warenkorb',
        content: new OA\JsonContent(
            ref: new Model(type: WarenkorbResponse::class, groups: [SerializerGruppen::WARENKORB]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_NOT_FOUND,
        description: 'Warenkorb unbekannt oder fremd, oder Ware unbekannt/gelöscht '
        . '(type /problems/ware-nicht-gefunden)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_CONFLICT,
        description: 'Ware verkauft (type /problems/ware-verkauft) oder Warenkorb voll, höchstens 50 Positionen '
        . '(type /problems/warenkorb-voll)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ware-ID fehlt, ist ungültig oder unbekannte Felder',
    )]
    public function positionenAdd(
        #[CurrentUser] Customer $customer,
        Uuid $id,
        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: ['allow_extra_attributes' => false, 'collect_extra_attributes_errors' => true],
        )] PositionHinzufuegenRequest $request,
    ): Response {
        $this->eigenerOder404(customer: $customer, id: $id);

        $ergebnis = $this->warenkorb->hinzufuegen(customer: $customer, wareId: $request->wareId());

        return $this->antwort(
            warenkorb: $this->eigenerOder404(customer: $customer, id: $id),
            status: $ergebnis === Hinzufuegeergebnis::Neu ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    #[Route(
        path: '/{id}/positionen/{positionId}',
        name: 'positionen_remove',
        requirements: ['id' => Requirement::UUID, 'positionId' => Requirement::UUID],
        methods: ['DELETE'],
    )]
    #[OA\Delete(summary: 'Position aus dem Warenkorb entfernen')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Position entfernt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_NOT_FOUND,
        description: 'Warenkorb unbekannt oder fremd, oder Position unbekannt bzw. nicht in diesem Warenkorb',
    )]
    public function positionenRemove(#[CurrentUser] Customer $customer, Uuid $id, Uuid $positionId): Response
    {
        if (
            !$this->warenkorb->gehoertCustomer(customer: $customer, warenkorbId: $id)
            || !$this->warenkorb->entfernen(customer: $customer, positionId: $positionId)
        ) {
            throw new NotFoundHttpException();
        }

        return $this->responder->noContent();
    }

    #[Route(path: '/{id}', name: 'clear', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Delete(summary: 'Warenkorb leeren (der Warenkorb bleibt bestehen)')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Warenkorb geleert')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: self::NICHT_GEFUNDEN)]
    public function clear(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        if (!$this->warenkorb->gehoertCustomer(customer: $customer, warenkorbId: $id)) {
            throw new NotFoundHttpException();
        }

        $this->warenkorb->leeren($customer);

        return $this->responder->noContent();
    }

    private function eigenerOder404(Customer $customer, Uuid $id): EigenerWarenkorb
    {
        return $this->warenkorb->eigenerMitId(customer: $customer, warenkorbId: $id)
            ?? throw new NotFoundHttpException();
    }

    private function antwort(EigenerWarenkorb $warenkorb, int $status): Response
    {
        return $this->responder->json(
            body: WarenkorbResponse::fromEigenem($warenkorb),
            status: $status,
            gruppen: [SerializerGruppen::WARENKORB],
        );
    }
}
