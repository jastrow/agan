<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Cart\AddCartItemRequest;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Cart\CartResponse;
use App\Api\V1\Response\PageResponse;
use App\Api\V1\SerializerGroups;
use App\Cart\AddToCartResult;
use App\Cart\CustomerCart;
use App\Cart\View\OwnCart;
use App\Entity\Customer;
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
#[Route(path: '/api/v1/me/warenkoerbe', name: 'api_v1_me_carts_')]
final readonly class CartController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
        . '/problems/authentication-required)';

    private const string NOT_FOUND = 'Warenkorb unbekannt oder gehört nicht zum angemeldeten Customer';

    public function __construct(
        private CustomerCart $cart,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'Eigene Warenkörbe auflisten (höchstens einer; Query-Parameter werden ignoriert)')]
    #[PageResponseSchema(
        itemClass: CartResponse::class,
        description: 'Seite mit 0 oder 1 Warenkorb',
        groups: [SerializerGroups::CART],
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    public function list(#[CurrentUser] Customer $customer): Response
    {
        $cart = $this->cart->findOwn($customer);
        $pagination = new PaginationQuery();

        return $this->responder->json(
            body: new PageResponse(
                items: $cart === null ? [] : [CartResponse::fromOwnCart($cart)],
                page: $pagination->page,
                limit: $pagination->limit,
                total: $cart === null ? 0 : 1,
            ),
            groups: [SerializerGroups::CART],
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Get(summary: 'Eigenen Warenkorb anzeigen')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Warenkorb mit Positionen, Summe (Cent) und Anzahl',
        content: new OA\JsonContent(
            ref: new Model(type: CartResponse::class, groups: [SerializerGroups::CART]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: self::NOT_FOUND)]
    public function show(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        return $this->respond(
            cart: $this->findOwnOr404(customer: $customer, id: $id),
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
            ref: new Model(type: CartResponse::class, groups: [SerializerGroups::CART]),
        ),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Warenkorb existierte bereits',
        content: new OA\JsonContent(
            ref: new Model(type: CartResponse::class, groups: [SerializerGroups::CART]),
        ),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    public function create(#[CurrentUser] Customer $customer): Response
    {
        $created = $this->cart->create($customer);
        $cart = $this->cart->findOwn($customer) ?? throw new NotFoundHttpException();

        if (!$created) {
            return $this->respond(cart: $cart, status: Response::HTTP_OK);
        }

        return $this->responder->created(
            body: CartResponse::fromOwnCart($cart),
            showRoute: 'api_v1_me_carts_show',
            id: $cart->id,
            groups: [SerializerGroups::CART],
        );
    }

    #[Route(
        path: '/{id}/positionen',
        name: 'items_add',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    #[OA\Post(summary: 'Ware in den Warenkorb legen')]
    #[OA\RequestBody(description: 'Unbekannte Felder führen zu 422.')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Ware neu hinzugefügt; Body ist der komplette Warenkorb',
        content: new OA\JsonContent(
            ref: new Model(type: CartResponse::class, groups: [SerializerGroups::CART]),
        ),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Ware war bereits im Warenkorb; Body ist der komplette Warenkorb',
        content: new OA\JsonContent(
            ref: new Model(type: CartResponse::class, groups: [SerializerGroups::CART]),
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
    public function addItem(
        #[CurrentUser] Customer $customer,
        Uuid $id,
        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: ['allow_extra_attributes' => false, 'collect_extra_attributes_errors' => true],
        )] AddCartItemRequest $request,
    ): Response {
        $this->findOwnOr404(customer: $customer, id: $id);

        $result = $this->cart->add(customer: $customer, articleId: $request->articleId());

        return $this->respond(
            cart: $this->findOwnOr404(customer: $customer, id: $id),
            status: $result === AddToCartResult::Added ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    #[Route(
        path: '/{id}/positionen/{positionId}',
        name: 'items_remove',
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
    public function removeItem(#[CurrentUser] Customer $customer, Uuid $id, Uuid $positionId): Response
    {
        if (
            !$this->cart->belongsToCustomer(customer: $customer, cartId: $id)
            || !$this->cart->remove(customer: $customer, itemId: $positionId)
        ) {
            throw new NotFoundHttpException();
        }

        return $this->responder->noContent();
    }

    #[Route(path: '/{id}', name: 'clear', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Delete(summary: 'Warenkorb leeren (der Warenkorb bleibt bestehen)')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Warenkorb geleert')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: self::NOT_FOUND)]
    public function clear(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        if (!$this->cart->belongsToCustomer(customer: $customer, cartId: $id)) {
            throw new NotFoundHttpException();
        }

        $this->cart->clear($customer);

        return $this->responder->noContent();
    }

    private function findOwnOr404(Customer $customer, Uuid $id): OwnCart
    {
        return $this->cart->findOwnById(customer: $customer, cartId: $id)
            ?? throw new NotFoundHttpException();
    }

    private function respond(OwnCart $cart, int $status): Response
    {
        return $this->responder->json(
            body: CartResponse::fromOwnCart($cart),
            status: $status,
            groups: [SerializerGroups::CART],
        );
    }
}
