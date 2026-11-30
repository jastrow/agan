<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Response\ProfileResponse;
use App\Entity\Customer;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Serializer\SerializerInterface;

#[OA\Tag(name: 'Customer')]
final readonly class ShowProfileController
{
    public function __construct(private SerializerInterface $serializer)
    {
    }

    #[Route(path: '/api/v1/me', name: 'api_v1_me_show', methods: ['GET'])]
    #[Security(name: 'Bearer')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Profil des angemeldeten Customers',
        content: new OA\JsonContent(ref: new Model(type: ProfileResponse::class)),
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNAUTHORIZED,
        description: 'Access-Token fehlt, ist ungültig/abgelaufen oder Konto gelöscht (application/problem+json, '
            . 'type /problems/authentication-required)',
    )]
    public function __invoke(#[CurrentUser] Customer $customer): JsonResponse
    {
        return JsonResponse::fromJsonString(
            $this->serializer->serialize(data: ProfileResponse::fromCustomer($customer), format: 'json'),
        );
    }
}
