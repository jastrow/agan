<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\MapAdminPayload;
use App\Api\OpenApi\PageResponseSchema;
use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Request\Admin\ArticleListFilterQuery;
use App\Api\V1\Request\Admin\ArticleRequest;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\Admin\ArticleResponse;
use App\Api\V1\Response\PageResponse;
use App\Article\Maintenance\ArticleMaintenance;
use App\Entity\Article;
use App\Repository\ArticleRepository;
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
#[Route(path: '/api/v1/admin/waren', name: 'api_v1_admin_articles_')]
#[Serialize]
final readonly class ArticleController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (type /problems/authentication-required)';
    private const string INVALID_BODY = 'Validierung fehlgeschlagen, Referenz unbekannt oder gelöscht, '
        . 'Eigenschaftswert ungültig oder unbekanntes Feld '
        . '(z. B. locked, lockedUntil, lockedBestellungId, verkauft, verkauftAm, bestellungId)';
    private const string CONFLICT = 'Revision veraltet (type /problems/revision-conflict) '
        . 'oder Ware verkauft (type /problems/ware-verkauft) '
        . 'oder Ware gesperrt und Preis geändert (type /problems/ware-gesperrt)';

    public function __construct(
        private ArticleRepository $repository,
        private ArticleMaintenance $maintenance,
        private ApiResponder $responder,
        private ClockInterface $clock,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    #[PageResponseSchema(itemClass: ArticleResponse::class, description: 'Waren-Seite, neueste zuerst')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Ungültige Pagination oder ungültiger Filter',
    )]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ArticleListFilterQuery $filter = new ArticleListFilterQuery(),
    ): PageResponse {
        $now = $this->now();

        return PageResponse::fromResultPage(
            resultPage: $this->repository->findPage(
                page: $pagination->page,
                limit: $pagination->limit,
                deleted: $filter->deleted,
                sold: $filter->sold,
            ),
            pagination: $pagination,
            mapper: static fn (Article $article): ArticleResponse => ArticleResponse::fromEntity(
                article: $article,
                now: $now,
            ),
        );
    }

    #[Route(path: '/{id}', name: 'show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Ware, auch wenn gelöscht oder verkauft',
        content: new OA\JsonContent(ref: new Model(type: ArticleResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Ware unbekannt')]
    public function show(Uuid $id): ArticleResponse
    {
        $article = $this->repository->findWithDetails($id) ?? throw new NotFoundHttpException();

        return ArticleResponse::fromEntity(article: $article, now: $this->now());
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: ArticleRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Angelegt; Header Location zeigt auf die Ware',
        content: new OA\JsonContent(ref: new Model(type: ArticleResponse::class)),
    )]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY, description: self::INVALID_BODY)]
    public function create(
        #[MapAdminPayload(validationGroups: ['Default', ArticleRequest::GROUP_CREATE])] ArticleRequest $request,
    ): Response {
        $article = $this->maintenance->create($request->toInput());

        return $this->responder->created(
            body: ArticleResponse::fromEntity(article: $article, now: $this->now()),
            showRoute: 'api_v1_admin_articles_show',
            id: $article->getId(),
        );
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    #[OA\RequestBody(
        required: true,
        description: 'Unbekannte Felder (z. B. aus GET-Antworten) werden mit 422 abgelehnt.',
        content: new OA\JsonContent(ref: new Model(type: ArticleRequest::class)),
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Geändert; enthält die neue revision',
        content: new OA\JsonContent(ref: new Model(type: ArticleResponse::class)),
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
        #[MapAdminPayload(validationGroups: ['Default', ArticleRequest::GROUP_UPDATE])] ArticleRequest $request,
    ): ArticleResponse {
        $article = $this->findActiveOrFail($id);
        $this->maintenance->update(
            article: $article,
            input: $request->toInput(),
            revision: $request->revision ?? throw new \LogicException(
                'revision durch Validierungsgruppe aendern garantiert',
            ),
        );

        return ArticleResponse::fromEntity(article: $article, now: $this->now());
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Soft Delete durchgeführt')]
    #[ProblemResponse(status: Response::HTTP_UNAUTHORIZED, description: self::UNAUTHORIZED)]
    #[ProblemResponse(status: Response::HTTP_NOT_FOUND, description: 'Ware unbekannt oder bereits gelöscht')]
    #[ProblemResponse(status: Response::HTTP_CONFLICT, description: 'Ware verkauft (type /problems/ware-verkauft) '
        . 'oder gesperrt (type /problems/ware-gesperrt)')]
    public function delete(Uuid $id): Response
    {
        $this->maintenance->delete($this->findActiveOrFail($id));

        return $this->responder->noContent();
    }

    private function findActiveOrFail(Uuid $id): Article
    {
        return $this->repository->findActiveWithDetails($id) ?? throw new NotFoundHttpException();
    }

    private function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
