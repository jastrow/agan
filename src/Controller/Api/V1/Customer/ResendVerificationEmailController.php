<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\EmailRequest;
use App\Customer\EmailVerificationSender;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Customer')]
final readonly class ResendVerificationEmailController
{
    public function __construct(private EmailVerificationSender $emailVerificationSender)
    {
    }

    #[Route(
        path: '/api/v1/customers/verify-email/resend',
        name: 'api_v1_customers_verify_email_resend',
        methods: ['POST'],
    )]
    #[RateLimit('verification_resend')]
    #[OA\Response(
        response: Response::HTTP_ACCEPTED,
        description: 'Immer gleiche Antwort; Mail nur, wenn die E-Mail zu einem unbestätigten, aktiven Konto gehört',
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
        $this->emailVerificationSender->resend($request->email);

        return new Response(status: Response::HTTP_ACCEPTED);
    }
}
