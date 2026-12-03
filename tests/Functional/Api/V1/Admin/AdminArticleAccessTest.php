<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/** All admin routes of article maintenance require an admin token. */
final class AdminArticleAccessTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string ID = '0190a0a0-0000-7000-8000-000000000001';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        $resources = [
            'manufacturers',
            'product-types',
            'colors',
            'product-models',
            'product-versions',
            'product-attributes',
            'articles',
        ];
        foreach ($resources as $resource) {
            $base = '/api/v1/admin/' . $resource;
            yield $resource . ' List' => ['GET', $base];
            yield $resource . ' Detail' => ['GET', $base . '/' . self::ID];
            yield $resource . ' Create' => ['POST', $base];
            yield $resource . ' Update' => ['PUT', $base . '/' . self::ID];
            yield $resource . ' Delete' => ['DELETE', $base . '/' . self::ID];
        }
    }

    #[DataProvider('routes')]
    public function testWithoutTokenReturns401(string $method, string $uri): void
    {
        $client = self::createClient();

        $client->jsonRequest($method, $uri, ['name' => 'X']);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    #[DataProvider('routes')]
    public function testWithCustomerTokenReturns401(string $method, string $uri): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->jsonRequest($method, $uri, ['name' => 'X'], $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }
}
