<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Error;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ErrorPagesTest extends WebTestCase
{
    public function test404IsHtmlPage(): void
    {
        $client = self::createClient(['debug' => false]);
        $client->request('GET', '/gibt-es-nicht');

        self::assertResponseStatusCodeSame(404);
        self::assertStringStartsWith('text/html', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertSelectorTextContains('h1', 'Seite nicht gefunden');
        self::assertSelectorExists('nav a[href^="/login"]');
    }

    public function testApiErrorRemainsProblemJson(): void
    {
        $client = self::createClient(['debug' => false]);
        $client->request('GET', '/api/v1/gibt-es-nicht');

        self::assertResponseStatusCodeSame(404);
        $type = (string) $client->getResponse()->headers->get('Content-Type');
        self::assertStringStartsWith('application/problem+json', $type);
    }
}
