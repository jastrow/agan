<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Response\AdminResponse;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Admin')]
final readonly class ShowAdminController
{
    #[Route(path: '/api/v1/admin/me', name: 'api_v1_admin_me_show', methods: ['GET'])]
    #[Security(name: 'Bearer')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Angemeldeter Admin',
        content: new OA\JsonContent(ref: new Model(type: AdminResponse::class)),
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNAUTHORIZED,
        description: 'Access-Token fehlt oder ist ungültig/abgelaufen (application/problem+json, '
            . 'type /problems/authentication-required)',
    )]
    #[Serialize]
    public function __invoke(#[CurrentUser] UserInterface $admin): AdminResponse
    {
        return new AdminResponse($admin->getUserIdentifier());
    }
}
