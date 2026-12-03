<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Response\Order\OrderResponse;
use App\Api\V1\SerializerGroups;
use App\Entity\Customer;
use App\Order\CustomerOrderFlow;
use App\Order\OrderThrottle;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Bestellung')]
#[Route(path: '/api/v1/me/bestellungen', name: 'api_v1_me_orders_')]
final readonly class OrderController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
        . '/problems/authentication-required)';
    private const string TOO_MANY = 'Höchstens 5 Versuche pro Stunde (type /problems/too-many-requests, '
        . 'Header Retry-After); auch abgelehnte Versuche zählen';
    private const string NOT_FOUND = 'Bestellung unbekannt oder gehört nicht zum eigenen Konto '
        . '(type /problems/bestellung-nicht-gefunden)';
    private const string ARTICLES_SCHEMA_REF = '#/components/schemas/ArticlesNotOrderableProblemDetails';

    public function __construct(
        private CustomerOrderFlow $order,
        private OrderThrottle $throttle,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'start', methods: ['POST'])]
    #[Security(name: 'Bearer')]
    #[OA\Post(summary: 'Bestellung aus dem eigenen Warenkorb starten und die Waren 60 Minuten sperren')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Bestellung gestartet; alle Waren sind bis lockedUntil gesperrt (kein Location-Header)',
        content: new OA\JsonContent(
            ref: new Model(type: OrderResponse::class, groups: [SerializerGroups::ORDER]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_CONFLICT,
        description: 'Warenkorb leer (type /problems/warenkorb-leer), Waren nicht bestellbar mit Liste waren '
        . '(type /problems/waren-nicht-bestellbar), Warenkorb voll (type /problems/warenkorb-voll) oder '
        . 'gleichzeitige Änderung (type /problems/bestellung-konflikt); es wird nichts gesperrt',
        schemaRef: self::ARTICLES_SCHEMA_REF,
    )]
    #[ProblemResponse(status: Response::HTTP_TOO_MANY_REQUESTS, description: self::TOO_MANY)]
    #[Serialize(
        code: Response::HTTP_CREATED,
        context: [AbstractNormalizer::GROUPS => [SerializerGroups::ORDER]],
    )]
    public function start(#[CurrentUser] Customer $customer): OrderResponse
    {
        $this->throttle->start(OrderThrottle::keyForCustomer($customer));

        return OrderResponse::fromEntity($this->order->start($customer));
    }

    #[Route(
        path: '/{id}/abschliessen',
        name: 'complete',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    #[Security(name: 'Bearer')]
    #[OA\Post(summary: 'Laufende Bestellung abschließen; die Waren gelten als verkauft')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Bestellung abgeschlossen (Status bestellt); bestellte Positionen sind aus dem Warenkorb entfernt',
        content: new OA\JsonContent(
            ref: new Model(type: OrderResponse::class, groups: [SerializerGroups::ORDER]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: self::NOT_FOUND)]
    #[ProblemResponse(
        status: Response::HTTP_CONFLICT,
        description: 'Bestellung abgelaufen (type /problems/bestellung-abgelaufen), abgebrochen '
        . '(type /problems/bestellung-abgebrochen), bereits abgeschlossen (type /problems/bestellung-abgeschlossen), '
        . 'Waren nicht mehr bestellbar mit Liste waren (type /problems/waren-nicht-bestellbar) oder '
        . 'gleichzeitige Änderung (type /problems/bestellung-konflikt)',
        schemaRef: self::ARTICLES_SCHEMA_REF,
    )]
    #[ProblemResponse(status: Response::HTTP_TOO_MANY_REQUESTS, description: self::TOO_MANY)]
    #[Serialize(context: [AbstractNormalizer::GROUPS => [SerializerGroups::ORDER]])]
    public function complete(#[CurrentUser] Customer $customer, Uuid $id): OrderResponse
    {
        $this->throttle->complete(OrderThrottle::keyForCustomer($customer));

        return OrderResponse::fromEntity($this->order->complete(customer: $customer, id: $id));
    }

    #[Route(path: '/{id}', name: 'cancel', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[Security(name: 'Bearer')]
    #[OA\Delete(summary: 'Bestellung abbrechen und die Sperren freigeben (idempotent)')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Bestellung abgebrochen oder bereits abgebrochen')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: self::NOT_FOUND)]
    #[ProblemResponse(
        status: Response::HTTP_CONFLICT,
        description: 'Bestellung bereits abgeschlossen (type /problems/bestellung-abgeschlossen) '
        . 'oder gleichzeitige Änderung (type /problems/bestellung-konflikt)',
    )]
    public function cancel(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        $this->order->cancel(customer: $customer, id: $id);

        return $this->responder->noContent();
    }
}
