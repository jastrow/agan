<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\ChangePasswordRequest;
use App\Customer\PasswordChanger;
use App\Entity\Customer;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Customer')]
final readonly class ChangePasswordController
{
    public function __construct(private PasswordChanger $passwordChanger)
    {
    }

    #[Route(path: '/api/v1/me/password', name: 'api_v1_me_password_change', methods: ['PUT'])]
    #[Security(name: 'Bearer')]
    #[OA\Response(
        response: Response::HTTP_NO_CONTENT,
        description: 'Passwort geändert, alle Refresh-Tokens entwertet (Access-Token gilt bis zum Ablauf)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNAUTHORIZED,
        description: 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
            . '/problems/authentication-required)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Aktuelles Passwort fehlt/falsch oder neues Passwort erfüllt die Regeln nicht '
            . '(application/problem+json mit violations)',
    )]
    public function __invoke(
        #[CurrentUser] Customer $customer,
        #[MapRequestPayload(acceptFormat: 'json')] ChangePasswordRequest $request,
    ): Response {
        $this->passwordChanger->change(customer: $customer, newPlainPassword: $request->newPassword);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
