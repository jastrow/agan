<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\ConfirmPasswordResetRequest;
use App\Customer\PasswordResetConfirmer;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Customer')]
final readonly class ConfirmPasswordResetController
{
    public function __construct(private PasswordResetConfirmer $passwordResetConfirmer)
    {
    }

    #[Route(path: '/api/v1/auth/password-reset/confirm', name: 'api_v1_auth_password_reset_confirm', methods: ['POST'])]
    #[OA\Response(
        response: Response::HTTP_NO_CONTENT,
        description: 'Neues Passwort gesetzt, Token verbraucht, alle Refresh-Tokens entwertet',
    )]
    #[ProblemResponse(
        status: Response::HTTP_BAD_REQUEST,
        description: 'Token ungültig, bereits benutzt oder abgelaufen (application/problem+json, type '
            . '/problems/reset-token-invalid, /problems/reset-token-expired)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Token fehlt oder neues Passwort erfüllt die Regeln nicht; der Token bleibt gültig '
            . '(application/problem+json mit violations)',
    )]
    public function __invoke(#[MapRequestPayload(acceptFormat: 'json')] ConfirmPasswordResetRequest $request): Response
    {
        $this->passwordResetConfirmer->confirm(resetToken: $request->token, newPlainPassword: $request->newPassword);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
