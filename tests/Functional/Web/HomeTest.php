<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeTest extends WebTestCase
{
    public function testHomepageWithoutLoginReturnsHtmlWithImportmap(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('text/html', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertSelectorExists('html[lang="de"]');
        self::assertSelectorExists('script[type="importmap"]');

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('"bootstrap"', $html);
        self::assertStringContainsString('"@hotwired/stimulus"', $html);
        self::assertStringContainsString('"@hotwired/turbo"', $html);
    }

    public function testApiSetsNoSessionCookie(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/health');

        self::assertNull($client->getResponse()->headers->getCookies()[0] ?? null);
    }

    public function testHomepageSetsNoSessionCookie(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }
}
