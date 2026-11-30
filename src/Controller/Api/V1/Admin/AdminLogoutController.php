<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\LogoutRequest;
use App\Security\RefreshTokenRevoker;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Admin')]
final readonly class AdminLogoutController
{
    public function __construct(private RefreshTokenRevoker $refreshTokenRevoker)
    {
    }

    #[Route(path: '/api/v1/admin/logout', name: 'api_v1_admin_logout', methods: ['POST'])]
    #[Security(name: 'Bearer')]
    #[OA\Post(summary: 'Admin abmelden und übergebenes Refresh-Token entwerten')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Abgemeldet, Refresh-Token entwertet')]
    #[ProblemResponse(
        status: Response::HTTP_UNAUTHORIZED,
        description: 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
            . '/problems/authentication-required)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Refresh-Token fehlt (application/problem+json mit violations)',
    )]
    public function __invoke(
        #[CurrentUser] UserInterface $admin,
        #[MapRequestPayload(acceptFormat: 'json')] LogoutRequest $request,
    ): Response {
        $this->refreshTokenRevoker->revokeOwnedBy(refreshToken: $request->refreshToken, owner: $admin);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
