<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Warenkorb\PositionHinzufuegenRequest;
use App\Api\V1\Response\Warenkorb\WarenkorbResponse;
use App\Api\V1\SerializerGruppen;
use App\Entity\Customer;
use App\Warenkorb\CustomerWarenkorb;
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
#[Route(path: '/api/v1/me/warenkoerbe', name: 'api_v1_me_warenkoerbe_')]
final readonly class WarenkorbController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
        . '/problems/authentication-required)';

    public function __construct(
        private CustomerWarenkorb $warenkorb,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'show', methods: ['GET'])]
    #[Security(name: 'Bearer')]
    #[OA\Get(summary: 'Eigenen Warenkorb anzeigen')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Warenkorb mit Positionen, Summe (Cent) und Anzahl',
        content: new OA\JsonContent(
            ref: new Model(type: WarenkorbResponse::class, groups: [SerializerGruppen::WARENKORB]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    public function show(#[CurrentUser] Customer $customer): Response
    {
        return $this->antwort(customer: $customer, status: Response::HTTP_OK);
    }

    #[Route(path: '/positionen', name: 'add', methods: ['POST'])]
    #[Security(name: 'Bearer')]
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
        description: 'Ware unbekannt oder gelöscht (type /problems/ware-nicht-gefunden)',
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
    public function add(
        #[CurrentUser] Customer $customer,
        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: ['allow_extra_attributes' => false, 'collect_extra_attributes_errors' => true],
        )] PositionHinzufuegenRequest $request,
    ): Response {
        $ergebnis = $this->warenkorb->hinzufuegen(customer: $customer, wareId: $request->wareId());

        return $this->antwort(
            customer: $customer,
            status: $ergebnis === Hinzufuegeergebnis::Neu ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    #[Route(path: '/positionen/{id}', name: 'remove', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[Security(name: 'Bearer')]
    #[OA\Delete(summary: 'Position aus dem Warenkorb entfernen')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Position entfernt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_NOT_FOUND,
        description: 'Position unbekannt oder gehört nicht zum eigenen Warenkorb',
    )]
    public function remove(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        if (!$this->warenkorb->entfernen(customer: $customer, positionId: $id)) {
            throw new NotFoundHttpException();
        }

        return $this->responder->noContent();
    }

    #[Route(path: '', name: 'clear', methods: ['DELETE'])]
    #[Security(name: 'Bearer')]
    #[OA\Delete(summary: 'Warenkorb leeren')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Warenkorb geleert')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    public function clear(#[CurrentUser] Customer $customer): Response
    {
        $this->warenkorb->leeren($customer);

        return $this->responder->noContent();
    }

    private function antwort(Customer $customer, int $status): Response
    {
        return $this->responder->json(
            body: WarenkorbResponse::fromAnsicht($this->warenkorb->anzeigen($customer)),
            status: $status,
            gruppen: [SerializerGruppen::WARENKORB],
        );
    }
}
