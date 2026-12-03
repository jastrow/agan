<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\MapAdminPayload;
use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Admin\ListFilterQuery;
use App\Api\V1\Request\Admin\NameRequest;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\MasterDataResponse;
use App\Api\V1\Response\PageResponse;
use App\Article\Maintenance\MasterDataMaintenance;
use App\Entity\Manufacturer;
use App\Repository\ManufacturerRepository;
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
#[Route(path: '/api/v1/admin/manufacturers', name: 'api_v1_admin_manufacturers_')]
#[Serialize]
final readonly class ManufacturerController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (type /problems/authentication-required)';
    private const string INVALID_BODY = 'Validierung fehlgeschlagen, Name vergeben oder unbekanntes Feld';

    public function __construct(
        private ManufacturerRepository $repository,
        private MasterDataMaintenance $maintenance,
        private ApiResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[PageResponseSchema(itemClass: MasterDataResponse::class, description: 'Hersteller-Seite')]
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
            mapper: MasterDataResponse::fromEntity(...),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Hersteller, auch wenn gelöscht',
        content: new OA\JsonContent(ref: new Model(type: MasterDataResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt')]
    public function show(Uuid $id): MasterDataResponse
    {
        return MasterDataResponse::fromEntity($this->findOrFail($id));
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
        content: new OA\JsonContent(ref: new Model(type: MasterDataResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function create(#[MapAdminPayload] NameRequest $request): Response
    {
        $manufacturer = new Manufacturer($request->name);
        $this->maintenance->create($manufacturer);

        return $this->responder->created(
            body: MasterDataResponse::fromEntity($manufacturer),
            showRoute: 'api_v1_admin_manufacturers_show',
            id: $manufacturer->getId(),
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
        content: new OA\JsonContent(ref: new Model(type: MasterDataResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt oder gelöscht')]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function update(Uuid $id, #[MapAdminPayload] NameRequest $request): MasterDataResponse
    {
        $manufacturer = $this->findActiveOrFail($id);
        $this->maintenance->rename(masterDataItem: $manufacturer, name: $request->name);

        return MasterDataResponse::fromEntity($manufacturer);
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Hersteller unbekannt oder bereits gelöscht')]
    public function delete(Uuid $id): Response
    {
        $this->maintenance->delete($this->findActiveOrFail($id));

        return $this->responder->noContent();
    }

    private function findOrFail(Uuid $id): Manufacturer
    {
        return $this->repository->find($id) ?? throw new NotFoundHttpException();
    }

    private function findActiveOrFail(Uuid $id): Manufacturer
    {
        return $this->repository->findActive($id) ?? throw new NotFoundHttpException();
    }
}
