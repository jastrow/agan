<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Katalog;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * Katalog-GET ignoriert jedes Token; schreibende Methoden und geschützte Pfade bleiben geschützt.
 */
final class KatalogAccessTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string LIST_URI = '/api/v1/hersteller';

    /**
     * @return iterable<string, array{string}>
     */
    public static function tokenArten(): iterable
    {
        yield 'admin' => ['admin'];
        yield 'verifizierter customer' => ['verifiziert'];
        yield 'unbestätigter customer' => ['unbestaetigt'];
        yield 'gelöschter customer' => ['geloescht'];
        yield 'ungültiges token' => ['ungueltig'];
        yield 'abgelaufenes token' => ['abgelaufen'];
    }

    #[DataProvider('tokenArten')]
    public function testListWithAnyTokenEqualsResponseWithoutToken(string $art): void
    {
        $client = self::createClient();
        HerstellerFactory::createOne(['name' => 'Bosch']);
        $header = $this->headerFuer($art);

        $client->request('GET', self::LIST_URI);
        $erwartet = (string) $client->getResponse()->getContent();
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $client->request('GET', self::LIST_URI, server: $header);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($erwartet, (string) $client->getResponse()->getContent());
    }

    #[DataProvider('tokenArten')]
    public function testShowWithAnyTokenEqualsResponseWithoutToken(string $art): void
    {
        $client = self::createClient();
        $uri = self::LIST_URI . '/' . Uuid::v7()->toRfc4122();
        $header = $this->headerFuer($art);

        $client->request('GET', $uri);
        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
        $erwartet = $this->decodeJsonResponse($client);

        $client->request('GET', $uri, server: $header);

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
        self::assertSame($erwartet, $this->decodeJsonResponse($client));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function schreibendeMethoden(): iterable
    {
        foreach (['POST', 'PUT', 'DELETE'] as $methode) {
            yield $methode . ' Liste' => [$methode, self::LIST_URI];
            yield $methode . ' Detail' => [$methode, self::LIST_URI . '/018f0000-0000-7000-8000-000000000000'];
        }
    }

    #[DataProvider('schreibendeMethoden')]
    public function testWriteMethodsOnKatalogPathReturn405Problem(string $methode, string $uri): void
    {
        $client = self::createClient();

        $client->request($methode, $uri);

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

        $client->request('GET', '/api/v1/admin/hersteller', server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    /**
     * @return array{HTTP_AUTHORIZATION: string}
     */
    private function headerFuer(string $art): array
    {
        return $this->bearerHeader(match ($art) {
            'admin' => $this->adminAccessToken(),
            'verifiziert' => $this->accessTokenFor(CustomerFactory::new()->verified()->create()),
            'unbestaetigt' => $this->accessTokenFor(CustomerFactory::createOne()),
            'geloescht' => $this->accessTokenFor(CustomerFactory::new()->verified()->deleted()->create()),
            'abgelaufen' => $this->abgelaufenesToken(),
            default => 'kein.gueltiges.token',
        });
    }

    private function abgelaufenesToken(): string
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
