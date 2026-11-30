<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\UpdateProfileRequest;
use App\Api\V1\Response\ProfileResponse;
use App\Customer\ProfileUpdater;
use App\Entity\Customer;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Serializer\SerializerInterface;

#[OA\Tag(name: 'Customer')]
final readonly class UpdateProfileController
{
    public function __construct(
        private ProfileUpdater $profileUpdater,
        private SerializerInterface $serializer,
    ) {
    }

    #[Route(path: '/api/v1/me', name: 'api_v1_me_update', methods: ['PATCH'])]
    #[Security(name: 'Bearer')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Gesendete Felder übernommen. Bei neuer E-Mail steht sie bis zur Bestätigung in pendingEmail; '
            . 'die Bestätigungs-E-Mail geht an die neue Adresse.',
        content: new OA\JsonContent(ref: new Model(type: ProfileResponse::class)),
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNAUTHORIZED,
        description: 'Access-Token fehlt, ist ungültig/abgelaufen oder Konto gelöscht (application/problem+json, '
            . 'type /problems/authentication-required)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNSUPPORTED_MEDIA_TYPE,
        description: 'Body ist kein application/json (application/problem+json, type about:blank)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Validierung fehlgeschlagen (auch null-Werte), aktuelles Passwort bei E-Mail-Änderung '
            . 'fehlt/falsch oder E-Mail vergeben (application/problem+json mit violations)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_TOO_MANY_REQUESTS,
        description: 'Mehr als 3 E-Mail-Änderungen pro Stunde (application/problem+json, Header Retry-After)',
    )]
    public function __invoke(
        #[CurrentUser] Customer $customer,
        #[MapRequestPayload(acceptFormat: 'json')] UpdateProfileRequest $request,
    ): JsonResponse {
        $this->profileUpdater->update(customer: $customer, request: $request);

        return JsonResponse::fromJsonString(
            $this->serializer->serialize(data: ProfileResponse::fromCustomer($customer), format: 'json'),
        );
    }
}
