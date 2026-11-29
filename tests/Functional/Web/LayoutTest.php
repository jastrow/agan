<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LayoutTest extends WebTestCase
{
    public function testNavbarEnthaeltShopUndAdminLink(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('nav.navbar a[href="/"]');
        self::assertSelectorExists('nav.navbar a[href="/admin/waren"]');
        self::assertSelectorExists('main.container');
    }

    public function testFlashContainerIstVorhandenUndLeer(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertSelectorExists('#flash-meldungen');
        self::assertCount(0, $crawler->filter('#flash-meldungen .alert'));
    }

    public function testKeinWarenkorbKasseOderKundenLoginLink(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        foreach (['/kasse', '/login', '/kunde'] as $teil) {
            self::assertCount(0, $crawler->filter(sprintf('nav a[href^="%s"]', $teil)), $teil);
        }
    }

    public function testNavbarEnthaeltWarenkorbLinkMitBadge(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertSelectorExists('nav.navbar a[href="/warenkorb"]');
        self::assertSelectorTextSame('nav.navbar a[href="/warenkorb"] #warenkorb-badge .badge', '0');
    }

    public function testNavHatAriaLabelUndBadgeVisuellVersteckterText(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertSelectorExists('nav.navbar[aria-label="Hauptnavigation"]');
        self::assertSelectorTextSame('#warenkorb-badge .visually-hidden', 'Artikel im Warenkorb');
    }

    public function testFlashWrapperKommtGenauEinmalVor(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('#flash-meldungen.container'));
    }
}
