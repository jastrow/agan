<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\VerifyEmailRequest;
use App\Customer\EmailVerificationConfirmer;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Customer')]
final readonly class VerifyEmailController
{
    public function __construct(private EmailVerificationConfirmer $emailVerificationConfirmer)
    {
    }

    #[Route(path: '/api/v1/customers/verify-email', name: 'api_v1_customers_verify_email', methods: ['POST'])]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'E-Mail-Adresse bestätigt')]
    #[ProblemResponse(
        status: Response::HTTP_BAD_REQUEST,
        description: 'Link ungültig, abgelaufen, überholt, Konto gelöscht oder neue E-Mail inzwischen vergeben '
            . '(application/problem+json, type /problems/verification-link-invalid, '
            . '/problems/verification-link-expired, /problems/verification-link-superseded, '
            . '/problems/verification-account-deleted, /problems/email-already-taken)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Link-Parameter fehlen oder sind ungültig (application/problem+json mit violations)',
    )]
    public function __invoke(#[MapRequestPayload(acceptFormat: 'json')] VerifyEmailRequest $request): Response
    {
        $this->emailVerificationConfirmer->confirm($request->zuEingabe());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
