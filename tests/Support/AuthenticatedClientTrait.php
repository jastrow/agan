<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-Authentifizierung für WebTestCases. `loginUser()` greift bei der stateless API-Firewall nicht,
 * deshalb wird der Access-Token direkt über Lexik erzeugt und je Request als Header mitgegeben.
 */
trait AuthenticatedClientTrait
{
    private const string LOGIN_URI = '/api/v1/auth/login';

    private function accessTokenFor(Customer $customer): string
    {
        $tokenManager = self::getContainer()->get(JWTTokenManagerInterface::class);
        self::assertInstanceOf(JWTTokenManagerInterface::class, $tokenManager);

        return $tokenManager->create($customer);
    }

    /**
     * @return array{HTTP_AUTHORIZATION: string}
     */
    private function bearerHeaderFor(Customer $customer): array
    {
        return $this->bearerHeader($this->accessTokenFor($customer));
    }

    /**
     * @return array{HTTP_AUTHORIZATION: string}
     */
    private function bearerHeader(string $accessToken): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken];
    }

    /**
     * Login über die API; schlägt fehl, wenn keine Tokens zurückkommen.
     *
     * @return array{token: string, refreshToken: string}
     */
    private function loginViaApi(
        KernelBrowser $client,
        string $email,
        string $password = CustomerFactory::PASSWORD,
    ): array {
        $client->jsonRequest('POST', self::LOGIN_URI, ['email' => $email, 'password' => $password]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsString($body['token'] ?? null);
        self::assertIsString($body['refreshToken'] ?? null);

        return ['token' => $body['token'], 'refreshToken' => $body['refreshToken']];
    }
}
