<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;

final class RememberMeTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    public function testCookieWirdNurMitCheckboxGesetzt(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->customerEinloggen($client, 'max@example.com');

        self::assertNull($client->getCookieJar()->get('REMEMBERME'));
    }

    public function testCookieIstHttponlyLaxUnd30Tage(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);

        $cookie = $this->cookie($client->getResponse()->headers->getCookies());
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertEqualsWithDelta(time() + 2592000, $cookie->getExpiresTime(), 120);
    }

    public function testCookieIstSecureBeiHttps(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $server = ['HTTPS' => 'on'];

        $client->request('GET', '/login', server: $server);
        $client->submitForm('Anmelden', [
            '_username' => 'max@example.com',
            '_password' => CustomerFactory::PASSWORD,
            '_remember_me' => true,
        ], serverParameters: $server);

        $cookie = $this->cookie($client->getResponse()->headers->getCookies());
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isSecure());
    }

    public function testWiederanmeldungOhneSessionZeigtNamenImHeader(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);

        $client->getCookieJar()->expire('MOCKSESSID');
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));
        $client->request('GET', '/');

        self::assertSelectorTextContains('nav.navbar', 'Max Muster');
    }

    /**
     * @param array<int, Cookie> $cookies
     */
    private function cookie(array $cookies): ?Cookie
    {
        foreach ($cookies as $cookie) {
            if ('REMEMBERME' === $cookie->getName()) {
                return $cookie;
            }
        }

        return null;
    }
}
