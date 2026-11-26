<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class AdminAccessTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string ME_URI = '/api/v1/admin/me';
    private const string CUSTOMER_ME_URI = '/api/v1/me';

    public function testMeWithoutTokenReturns401Problem(): void
    {
        $client = self::createClient();

        $client->request('GET', self::ME_URI);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testMeWithAdminTokenReturnsOnlyUsername(): void
    {
        $client = self::createClient();

        $client->request('GET', self::ME_URI, server: $this->bearerHeader($this->adminAccessToken()));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['username' => 'admin'], $this->decodeJsonResponse($client));
        self::assertSame(['username'], array_keys($this->decodeJsonResponse($client)));
    }

    public function testMeWithCustomerTokenReturns401(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request('GET', self::ME_URI, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testCustomerMeWithAdminTokenReturns401(): void
    {
        $client = self::createClient();

        $client->request('GET', self::CUSTOMER_ME_URI, server: $this->bearerHeader($this->adminAccessToken()));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testMeWithInvalidTokenReturns401Problem(): void
    {
        $client = self::createClient();

        $client->request('GET', self::ME_URI, server: $this->bearerHeader('kein.gueltiges.token'));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }
}
