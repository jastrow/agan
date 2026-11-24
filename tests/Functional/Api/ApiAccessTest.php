<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ApiAccessTest extends WebTestCase
{
    public function testApiDocIsPublicAndReturnsOpenApi(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/doc');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $spec = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($spec);
        self::assertArrayHasKey('openapi', $spec);
        self::assertArrayHasKey('/api/v1/health', $spec['paths']);
    }

    public function testApiDoesNotStartSession(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/health');

        self::assertResponseNotHasCookie('PHPSESSID');
    }
}
