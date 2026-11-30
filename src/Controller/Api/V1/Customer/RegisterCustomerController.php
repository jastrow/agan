<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\Request\RegisterCustomerRequest;
use App\Api\V1\Response\ProfileResponse;
use App\Customer\CustomerRegistration;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;

#[OA\Tag(name: 'Customer')]
final readonly class RegisterCustomerController
{
    public function __construct(
        private CustomerRegistration $customerRegistration,
        private SerializerInterface $serializer,
    ) {
    }

    #[Route(path: '/api/v1/customers', name: 'api_v1_customers_register', methods: ['POST'])]
    #[RateLimit('registration')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Customer registriert (unbestätigt), Bestätigungs-E-Mail versendet',
        content: new OA\JsonContent(ref: new Model(type: ProfileResponse::class)),
    )]
    #[ProblemResponse(
        status: Response::HTTP_UNPROCESSABLE_ENTITY,
        description: 'Validierung fehlgeschlagen oder E-Mail vergeben (application/problem+json mit violations)',
    )]
    #[ProblemResponse(
        status: Response::HTTP_TOO_MANY_REQUESTS,
        description: 'Mehr als 3 Registrierungen pro Stunde (application/problem+json, Header Retry-After)',
    )]
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')] RegisterCustomerRequest $request,
    ): JsonResponse {
        $customer = $this->customerRegistration->register($request);

        return JsonResponse::fromJsonString(
            data: $this->serializer->serialize(data: ProfileResponse::fromCustomer($customer), format: 'json'),
            status: Response::HTTP_CREATED,
        );
    }
}
