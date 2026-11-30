<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\EmailRequest;
use App\Customer\PasswordResetRequester;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Customer')]
final readonly class RequestPasswordResetController
{
    public function __construct(private PasswordResetRequester $passwordResetRequester)
    {
    }

    #[Route(path: '/api/v1/auth/password-reset', name: 'api_v1_auth_password_reset', methods: ['POST'])]
    #[RateLimit('password_reset_request')]
    #[OA\Response(
        response: Response::HTTP_ACCEPTED,
        description: 'Immer gleiche Antwort; Mail mit Reset-Link (1 Stunde gültig) nur, wenn die E-Mail zu einem '
            . 'bestätigten, aktiven Konto gehört und die letzte Anforderung mindestens 5 Minuten zurückliegt',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'E-Mail fehlt (application/problem+json mit violations)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_TOO_MANY_REQUESTS,
        description: 'Mehr als 3 Anforderungen pro Stunde (application/problem+json, Header Retry-After)',
    )]
    public function __invoke(#[MapRequestPayload(acceptFormat: 'json')] EmailRequest $request): Response
    {
        $this->passwordResetRequester->request($request->email);

        return new Response(status: Response::HTTP_ACCEPTED);
    }
}
