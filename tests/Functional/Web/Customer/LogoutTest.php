<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LogoutTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    public function testLogoutPerPostMitCsrfMeldetAbUndLeitetAufStartseite(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');
        $client->followRedirect();

        $client->submitForm('Abmelden');

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorNotExists('form[action="/logout"]');
        self::assertSelectorExists('nav a[href^="/login"]');
    }

    public function testLogoutOhneCsrfMeldetNichtAb(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('POST', '/logout');
        $client->request('GET', '/');

        self::assertSelectorExists('form[action="/logout"]');
    }

    public function testLogoutPerGetNichtErlaubt(): void
    {
        $client = self::createClient();
        $client->request('GET', '/logout');

        self::assertResponseStatusCodeSame(405);
    }

    public function testLogoutLoeschtRememberMeCookie(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));
        $client->followRedirect();

        $client->submitForm('Abmelden');

        self::assertNull($client->getCookieJar()->get('REMEMBERME'));
    }
}
