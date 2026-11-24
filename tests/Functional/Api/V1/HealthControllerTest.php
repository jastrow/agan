<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1;

use App\Health\DatabaseHealthCheckInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class HealthControllerTest extends WebTestCase
{
    public function testHealthReturnsOkWithoutJwtWhenDatabaseIsReachable(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/health');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertJsonStringEqualsJsonString(
            '{"status":"ok","database":"ok"}',
            (string) $client->getResponse()->getContent(),
        );
    }

    public function testHealthReturnsServiceUnavailableWhenDatabaseIsUnreachable(): void
    {
        $client = self::createClient();
        $unhealthy = $this->createStub(DatabaseHealthCheckInterface::class);
        $unhealthy->method('isHealthy')->willReturn(false);
        self::getContainer()->set(DatabaseHealthCheckInterface::class, $unhealthy);

        $client->request('GET', '/api/v1/health');

        self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertJsonStringEqualsJsonString(
            '{"status":"error","database":"error"}',
            (string) $client->getResponse()->getContent(),
        );
    }

    public function testHealthAllowsConfiguredCorsOrigin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/health', server: ['HTTP_ORIGIN' => 'http://localhost:3000']);

        self::assertResponseHeaderSame('Access-Control-Allow-Origin', 'http://localhost:3000');
    }

    public function testHealthRejectsUnknownCorsOrigin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/health', server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseNotHasHeader('Access-Control-Allow-Origin');
    }
}
