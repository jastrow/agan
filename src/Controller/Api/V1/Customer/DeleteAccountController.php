<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\DeleteAccountRequest;
use App\Customer\AccountDeleter;
use App\Entity\Customer;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Customer')]
final readonly class DeleteAccountController
{
    public function __construct(private AccountDeleter $accountDeleter)
    {
    }

    #[Route(path: '/api/v1/me', name: 'api_v1_me_delete', methods: ['DELETE'])]
    #[Security(name: 'Bearer')]
    #[OA\Delete(summary: 'Eigenes Konto löschen')]
    #[OA\Response(
        response: Response::HTTP_NO_CONTENT,
        description: 'Konto gelöscht (Soft Delete), alle Refresh-Tokens entwertet',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNAUTHORIZED,
        description: 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
            . '/problems/authentication-required)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Aktuelles Passwort fehlt oder ist falsch (application/problem+json mit violations)',
    )]
    public function __invoke(
        #[CurrentUser] Customer $customer,
        // mapWhenEmpty: Ein leerer Body ergibt dieselbe 422 (currentPassword fehlt) wie ein leeres JSON-Objekt.
        #[MapRequestPayload(acceptFormat: 'json', mapWhenEmpty: true)] DeleteAccountRequest $request,
    ): Response {
        $this->accountDeleter->delete($customer);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
