<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\MapAdminPayload;
use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Admin\ListFilterQuery;
use App\Api\V1\Request\Admin\ProductModelRequest;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\ProductModelResponse;
use App\Api\V1\Response\PageResponse;
use App\Article\Maintenance\MasterDataMaintenance;
use App\Article\Maintenance\ProductModelMaintenance;
use App\Entity\ProductModel;
use App\Repository\ProductModelRepository;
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
#[Route(path: '/api/v1/admin/product-models', name: 'api_v1_admin_product_models_')]
#[Serialize]
final readonly class ProductModelController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (type /problems/authentication-required)';
    private const string INVALID_BODY = 'Validierung fehlgeschlagen, Name im Kontext vergeben, '
        . 'Referenz unbekannt oder gelöscht, Zuordnung geändert oder unbekanntes Feld';

    public function __construct(
        private ProductModelRepository $repository,
        private ProductModelMaintenance $maintenance,
        private MasterDataMaintenance $masterDataMaintenance,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[PageResponseSchema(itemClass: ProductModelResponse::class, description: 'Modell-Seite')]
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
            mapper: ProductModelResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Modell, auch wenn gelöscht',
        content: new OA\JsonContent(ref: new Model(type: ProductModelResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Modell unbekannt')]
    public function show(Uuid $id): ProductModelResponse
    {
        return ProductModelResponse::fromEntity($this->findOrFail($id));
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: ProductModelRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Angelegt; Header Location zeigt auf den Eintrag',
        content: new OA\JsonContent(ref: new Model(type: ProductModelResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function create(#[MapAdminPayload] ProductModelRequest $request): Response
    {
        $productModel = $this->maintenance->create($request);

        return $this->responder->created(
            body: ProductModelResponse::fromEntity($productModel),
            showRoute: 'api_v1_admin_product_models_show',
            id: $productModel->getId(),
        );
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: ProductModelRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Geändert',
        content: new OA\JsonContent(ref: new Model(type: ProductModelResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Modell unbekannt oder gelöscht')]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function update(Uuid $id, #[MapAdminPayload] ProductModelRequest $request): ProductModelResponse
    {
        $productModel = $this->findActiveOrFail($id);
        $this->maintenance->update(productModel: $productModel, request: $request);

        return ProductModelResponse::fromEntity($productModel);
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Modell unbekannt oder bereits gelöscht')]
    public function delete(Uuid $id): Response
    {
        $this->masterDataMaintenance->delete($this->findActiveOrFail($id));

        return $this->responder->noContent();
    }

    private function findOrFail(Uuid $id): ProductModel
    {
        return $this->repository->find($id) ?? throw new NotFoundHttpException();
    }

    private function findActiveOrFail(Uuid $id): ProductModel
    {
        return $this->repository->findActive($id) ?? throw new NotFoundHttpException();
    }
}
