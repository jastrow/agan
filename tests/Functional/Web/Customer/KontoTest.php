<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class KontoTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    public function testKontoOhneLoginLeitetAufLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testNachLoginWirdAufUrspruenglichAngefordertesKontoWeitergeleitet(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $client->request('GET', '/konto');
        $client->followRedirect();
        $client->submitForm('Anmelden', ['_username' => 'max@example.com', '_password' => CustomerFactory::PASSWORD]);

        self::assertResponseRedirects('http://localhost/konto');
    }

    public function testKontoZeigtProfilDesAngemeldetenCustomers(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Herr');
        self::assertSelectorTextContains('main', 'Max');
        self::assertSelectorTextContains('main', 'Muster');
        self::assertSelectorTextContains('main', '17.05.1990');
        self::assertSelectorTextContains('main', 'max@example.com');
        self::assertSelectorExists('main a[href="/konto/profil"]');
        self::assertSelectorExists('main a[href="/konto/email"]');
        self::assertSelectorTextContains('main a[href="/konto/email"]', 'E-Mail ändern');
        self::assertSelectorTextContains('main a[href="/konto/passwort"]', 'Passwort ändern');
        self::assertSelectorTextContains('main a[href="/konto/loeschen"]', 'Konto löschen');
    }

    public function testKontoZeigtAusstehendeEmail(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->withPendingEmail('neu@example.com')
            ->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto');

        self::assertSelectorTextContains('main', 'Ausstehende E-Mail: neu@example.com (Bestätigung offen)');
    }

    public function testKontoOhneAusstehendeEmailZeigtKeinenHinweis(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto');

        self::assertSelectorTextNotContains('main', 'Ausstehende E-Mail');
    }

    public function testKontoPerRememberMeErreichbar(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com', 'firstName' => 'Max']);
        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);

        $client->getCookieJar()->expire('MOCKSESSID');
        $client->request('GET', '/konto');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'max@example.com');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unterseiten(): iterable
    {
        yield 'profil' => ['/konto/profil'];
        yield 'email' => ['/konto/email'];
        yield 'passwort' => ['/konto/passwort'];
        yield 'loeschen' => ['/konto/loeschen'];
    }

    #[DataProvider('unterseiten')]
    public function testUnterseitenOhneLoginLeitenAufLogin(string $pfad): void
    {
        $client = self::createClient();

        foreach (['GET', 'POST'] as $methode) {
            $client->request($methode, $pfad);
            self::assertResponseRedirects('http://localhost/login', null, $methode . ' ' . $pfad);
        }
    }
}
