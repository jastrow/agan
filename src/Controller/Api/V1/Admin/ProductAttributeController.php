<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\MapAdminPayload;
use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Admin\ListFilterQuery;
use App\Api\V1\Request\Admin\ProductAttributeRequest;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\ProductAttributeResponse;
use App\Api\V1\Response\PageResponse;
use App\Article\Maintenance\MasterDataMaintenance;
use App\Article\Maintenance\ProductAttributeMaintenance;
use App\Entity\ProductAttribute;
use App\Repository\ProductAttributeRepository;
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
#[Route(path: '/api/v1/admin/product-attributes', name: 'api_v1_admin_product_attributes_')]
#[Serialize]
final readonly class ProductAttributeController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (type /problems/authentication-required)';
    private const string INVALID_BODY = 'Validierung fehlgeschlagen, Name im Warentyp vergeben, '
        . 'Warentyp unbekannt oder gelöscht, Zuordnung geändert oder unbekanntes Feld';

    public function __construct(
        private ProductAttributeRepository $repository,
        private ProductAttributeMaintenance $maintenance,
        private MasterDataMaintenance $masterDataMaintenance,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[PageResponseSchema(itemClass: ProductAttributeResponse::class, description: 'Eigenschaft-Seite')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ListFilterQuery $filter = new ListFilterQuery(),
    ): PageResponse {
        return PageResponse::fromResultPage(
            resultPage: $this->repository->findPage(
                page: $pagination->page,
                limit: $pagination->limit,
                deleted: $filter->deleted,
            ),
            pagination: $pagination,
            mapper: ProductAttributeResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Eigenschaft, auch wenn gelöscht',
        content: new OA\JsonContent(ref: new Model(type: ProductAttributeResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Eigenschaft unbekannt')]
    public function show(Uuid $id): ProductAttributeResponse
    {
        return ProductAttributeResponse::fromEntity($this->findOrFail($id));
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: ProductAttributeRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Angelegt; Header Location zeigt auf den Eintrag',
        content: new OA\JsonContent(ref: new Model(type: ProductAttributeResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function create(#[MapAdminPayload] ProductAttributeRequest $request): Response
    {
        $productAttribute = $this->maintenance->create($request);

        return $this->responder->created(
            body: ProductAttributeResponse::fromEntity($productAttribute),
            showRoute: 'api_v1_admin_product_attributes_show',
            id: $productAttribute->getId(),
        );
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: ProductAttributeRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Geändert',
        content: new OA\JsonContent(ref: new Model(type: ProductAttributeResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Eigenschaft unbekannt oder gelöscht')]
    #[ProblemResponse(
        status: Response::HTTP_CONFLICT,
        description: 'Datentyp nicht änderbar, weil Eigenschaftswerte existieren '
        . '(type /problems/product-attribute-data-type-locked)',
    )]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function update(Uuid $id, #[MapAdminPayload] ProductAttributeRequest $request): ProductAttributeResponse
    {
        $productAttribute = $this->findActiveOrFail($id);
        $this->maintenance->update(productAttribute: $productAttribute, request: $request);

        return ProductAttributeResponse::fromEntity($productAttribute);
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Eigenschaft unbekannt oder bereits gelöscht')]
    public function delete(Uuid $id): Response
    {
        $this->masterDataMaintenance->delete($this->findActiveOrFail($id));

        return $this->responder->noContent();
    }

    private function findOrFail(Uuid $id): ProductAttribute
    {
        return $this->repository->find($id) ?? throw new NotFoundHttpException();
    }

    private function findActiveOrFail(Uuid $id): ProductAttribute
    {
        return $this->repository->findActive($id) ?? throw new NotFoundHttpException();
    }
}
