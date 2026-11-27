<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alle Admin-Routen der Waren-Pflege verlangen ein Admin-Token.
 */
final class AdminWarenAccessTest extends WebTestCase
{
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string ID = '0190a0a0-0000-7000-8000-000000000001';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routen(): iterable
    {
        $ressourcen = ['hersteller', 'warentypen', 'farben', 'modelle', 'versionen', 'eigenschaften', 'waren'];
        foreach ($ressourcen as $ressource) {
            $basis = '/api/v1/admin/' . $ressource;
            yield $ressource . ' Liste' => ['GET', $basis];
            yield $ressource . ' Detail' => ['GET', $basis . '/' . self::ID];
            yield $ressource . ' Anlegen' => ['POST', $basis];
            yield $ressource . ' Aendern' => ['PUT', $basis . '/' . self::ID];
            yield $ressource . ' Loeschen' => ['DELETE', $basis . '/' . self::ID];
        }
    }

    #[DataProvider('routen')]
    public function testOhneTokenLiefert401(string $methode, string $uri): void
    {
        $client = self::createClient();

        $client->jsonRequest($methode, $uri, ['name' => 'X']);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    #[DataProvider('routen')]
    public function testMitCustomerTokenLiefert401(string $methode, string $uri): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->jsonRequest($methode, $uri, ['name' => 'X'], $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }
}
