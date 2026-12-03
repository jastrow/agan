<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Catalog;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/** Catalog GET ignores any token; write methods and protected paths stay protected. */
final class CatalogAccessTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string LIST_URI = '/api/v1/manufacturers';

    /**
     * @return iterable<string, array{string}>
     */
    public static function tokenKinds(): iterable
    {
        yield 'admin' => ['admin'];
        yield 'verified customer' => ['verifiziert'];
        yield 'unverified customer' => ['unbestaetigt'];
        yield 'deleted customer' => ['deleted'];
        yield 'invalid token' => ['ungueltig'];
        yield 'expired token' => ['abgelaufen'];
    }

    #[DataProvider('tokenKinds')]
    public function testListWithAnyTokenEqualsResponseWithoutToken(string $kind): void
    {
        $client = self::createClient();
        ManufacturerFactory::createOne(['name' => 'Bosch']);
        $header = $this->headerFor($kind);

        $client->request('GET', self::LIST_URI);
        $expected = (string) $client->getResponse()->getContent();
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $client->request('GET', self::LIST_URI, server: $header);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($expected, (string) $client->getResponse()->getContent());
    }

    #[DataProvider('tokenKinds')]
    public function testShowWithAnyTokenEqualsResponseWithoutToken(string $kind): void
    {
        $client = self::createClient();
        $uri = self::LIST_URI . '/' . Uuid::v7()->toRfc4122();
        $header = $this->headerFor($kind);

        $client->request('GET', $uri);
        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
        $expected = $this->decodeJsonResponse($client);

        $client->request('GET', $uri, server: $header);

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
        self::assertSame($expected, $this->decodeJsonResponse($client));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function writingMethods(): iterable
    {
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            yield $method . ' List' => [$method, self::LIST_URI];
            yield $method . ' Detail' => [$method, self::LIST_URI . '/018f0000-0000-7000-8000-000000000000'];
        }
    }

    #[DataProvider('writingMethods')]
    public function testWriteMethodsOnCatalogPathReturn405Problem(string $method, string $uri): void
    {
        $client = self::createClient();

        $client->request($method, $uri);

        $this->assertProblem($client, Response::HTTP_METHOD_NOT_ALLOWED, 'about:blank');
    }

    public function testCustomerMeStillRequiresToken(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/me');

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testAdminPathStillRequiresAdminToken(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request('GET', '/api/v1/admin/manufacturers', server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    /**
     * @return array{HTTP_AUTHORIZATION: string}
     */
    private function headerFor(string $kind): array
    {
        return $this->bearerHeader(match ($kind) {
            'admin' => $this->adminAccessToken(),
            'verifiziert' => $this->accessTokenFor(CustomerFactory::new()->verified()->create()),
            'unbestaetigt' => $this->accessTokenFor(CustomerFactory::createOne()),
            'deleted' => $this->accessTokenFor(CustomerFactory::new()->verified()->deleted()->create()),
            'abgelaufen' => $this->expiredToken(),
            default => 'kein.gueltiges.token',
        });
    }

    private function expiredToken(): string
    {
        $customer = CustomerFactory::new()->verified()->create();
        $encoder = self::getContainer()->get(JWTEncoderInterface::class);
        self::assertInstanceOf(JWTEncoderInterface::class, $encoder);
        $issuedAt = time() - 900 - 60;

        return $encoder->encode([
            'username' => $customer->getUserIdentifier(),
            'iat' => $issuedAt,
            'exp' => $issuedAt + 900,
        ]);
    }
}
