<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string MELDUNG = 'E-Mail oder Passwort ist falsch.';

    public function testLoginSeiteHatDeutscheBeschriftung(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('label[for="_username"]', 'E-Mail');
        self::assertSelectorExists('input[name="_password"]');
        self::assertSelectorExists('input[type="checkbox"][name="_remember_me"]');
        self::assertSelectorExists('input[name="_csrf_token"][data-controller="csrf-protection"]');
        self::assertSelectorNotExists('input[name="_target_path"]');
    }

    public function testLoginSeiteVerlinktRegistrierungUndErneutSenden(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertSelectorExists('main a[href="/registrierung"]');
        self::assertSelectorExists('main a[href="/registrierung/bestaetigung-erneut-senden"]');
    }

    public function testLoginMitBestaetigtemCustomerLeitetAufStartseite(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->customerEinloggen($client, 'max@example.com');
    }

    public function testLoginLeitetAufZielAusHeaderLink(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $crawler = $client->request('GET', '/warenkorb');
        $link = $crawler->filter('nav a[href^="/login"]');
        self::assertCount(1, $link);
        self::assertSame('/login?ziel=/warenkorb', $link->attr('href'));

        $client->click($link->link());
        $client->submitForm('Anmelden', ['_username' => 'max@example.com', '_password' => CustomerFactory::PASSWORD]);

        self::assertResponseRedirects('/warenkorb');
    }

    public function testFremdesZielFuehrtAufStartseite(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->customerAnmelden($client, 'max@example.com', loginPfad: '/login?ziel=' . urlencode('//evil.example/'));

        self::assertResponseRedirects('/');
    }

    public function testFalschesPasswortZeigtDeutscheMeldung(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->customerAnmelden($client, 'max@example.com', 'falsch');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MELDUNG);
        self::assertSelectorNotExists('nav a[href="/logout"]');
    }

    public function testUnbekannteEmailZeigtGleicheMeldung(): void
    {
        $client = self::createClient();

        $this->customerAnmelden($client, 'niemand@example.com');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MELDUNG);
    }

    public function testUnbestaetigterCustomerAbgelehntMitGleicherMeldung(): void
    {
        $client = self::createClient();
        CustomerFactory::createOne(['email' => 'neu@example.com']);

        $this->customerAnmelden($client, 'neu@example.com');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MELDUNG);
    }

    public function testGeloeschterCustomerAbgelehnt(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->deleted()->create(['email' => 'weg@example.com']);

        $this->customerAnmelden($client, 'weg@example.com');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MELDUNG);
    }

    public function testLoginOhneCsrfTokenAbgelehnt(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $client->request('POST', '/login', [
            '_username' => 'max@example.com',
            '_password' => CustomerFactory::PASSWORD,
        ], server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Das Formular ist abgelaufen. Bitte erneut anmelden.');
        self::assertSelectorNotExists('nav a[href="/logout"]');
    }

    public function testSechsterVersuchGedrosselt(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        // Zähler des Login-Throttlings liegt im Kernel; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        for ($i = 0; $i < 5; ++$i) {
            $this->customerAnmelden($client, 'max@example.com', 'falsch');
        }
        $this->customerAnmelden($client, 'max@example.com');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in');
        self::assertSelectorTextContains('.alert-danger', 'Minuten erneut versuchen.');
    }

    public function testAngemeldeterAufrufVonLoginLeitetAufStartseite(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/login');

        self::assertResponseRedirects('/');
    }
}
