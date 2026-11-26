<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\LogoutRequest;
use App\Entity\Customer;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Auth')]
final readonly class LogoutController
{
    public function __construct(private RefreshTokenManagerInterface $refreshTokenManager)
    {
    }

    #[Route('/api/v1/auth/logout', name: 'api_v1_auth_logout', methods: ['POST'])]
    #[Security(name: 'Bearer')]
    #[OA\Post(summary: 'Abmelden und Refresh-Token entwerten')]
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
        #[CurrentUser] Customer $customer,
        #[MapRequestPayload(acceptFormat: 'json')] LogoutRequest $request,
    ): Response {
        $refreshToken = $this->refreshTokenManager->get($request->refreshToken);

        // Unbekanntes oder fremdes Refresh-Token ergibt ebenfalls 204: Die Antwort verrät nicht,
        // ob ein Token existiert, und fremde Tokens bleiben unangetastet.

        if ($refreshToken !== null && $refreshToken->getUsername() === $customer->getUserIdentifier()) {
            $this->refreshTokenManager->delete($refreshToken);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
