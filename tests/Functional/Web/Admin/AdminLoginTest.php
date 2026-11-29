<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Tests\Support\AdminCredentials;
use App\Tests\Support\AdminWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminLoginTest extends WebTestCase
{
    use AdminWebLoginTrait;

    public function testLoginSeiteHatDeutscheBeschriftung(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/login');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('label[for="username"], label[for="_username"]', 'Benutzername');
        self::assertSelectorExists('input[name="_password"]');
        self::assertSelectorExists('button[type="submit"]');
        self::assertSelectorTextContains('button[type="submit"]', 'Anmelden');
    }

    public function testRichtigeZugangsdatenLeitenAufWarenliste(): void
    {
        $client = self::createClient();
        $this->anmelden($client, AdminCredentials::PASSWORD);

        self::assertResponseRedirects('/admin/waren');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
    }

    public function testFalschesPasswortZeigtDeutscheMeldung(): void
    {
        $client = self::createClient();
        $this->anmelden($client, 'falsch');

        self::assertResponseRedirects('/admin/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Benutzername oder Passwort ist falsch.');
    }

    public function testUnbekannterBenutzerZeigtGleicheMeldung(): void
    {
        $client = self::createClient();
        $this->anmelden($client, 'egal', 'niemand');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Benutzername oder Passwort ist falsch.');
    }

    public function testLoginOhneTokenUndFremdeOriginAbgelehnt(): void
    {
        $client = self::createClient();
        $client->request('POST', '/admin/login', [
            '_username' => AdminCredentials::USERNAME,
            '_password' => AdminCredentials::PASSWORD,
        ], server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseRedirects('/admin/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Das Formular ist abgelaufen. Bitte erneut anmelden.');
        $client->request('GET', '/admin/waren');
        self::assertResponseRedirects('/admin/login');
    }

    public function testSechsterVersuchGedrosselt(): void
    {
        $client = self::createClient();
        // Zähler des Login-Throttlings liegt im Kernel; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        for ($i = 0; $i < 5; ++$i) {
            $this->anmelden($client, 'falsch');
        }
        $this->anmelden($client, AdminCredentials::PASSWORD);

        self::assertResponseRedirects('/admin/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in');
        self::assertSelectorTextContains('.alert-danger', 'Minuten erneut versuchen.');

        $client->request('GET', '/admin/waren');
        self::assertResponseRedirects('/admin/login');
    }

    public function testLogoutPerPostLeitetAufLoginUndBeendetZugriff(): void
    {
        $client = self::createClient();
        $this->anmelden($client, AdminCredentials::PASSWORD);
        $client->followRedirect();

        $client->submitForm('Abmelden');
        self::assertResponseRedirects('/admin/login');

        $client->request('GET', '/admin/waren');
        self::assertResponseRedirects('/admin/login');
    }

    public function testLogoutPerGetNichtErlaubt(): void
    {
        $client = self::createClient();
        $this->adminEinloggen($client);
        $client->request('GET', '/admin/logout');

        self::assertResponseStatusCodeSame(405);
    }

    private function anmelden(
        KernelBrowser $client,
        string $passwort,
        string $benutzer = AdminCredentials::USERNAME,
    ): void {
        $client->request('GET', '/admin/login');
        $client->submitForm('Anmelden', ['_username' => $benutzer, '_password' => $passwort]);
    }
}
