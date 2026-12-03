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

    public function testLoginPageHasGermanLabels(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/login');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('label[for="username"], label[for="_username"]', 'Benutzername');
        self::assertSelectorExists('input[name="_password"]');
        self::assertSelectorExists('button[type="submit"]');
        self::assertSelectorTextContains('button[type="submit"]', 'Anmelden');
    }

    public function testCorrectCredentialsRedirectToArticleList(): void
    {
        $client = self::createClient();
        $this->logIn($client, AdminCredentials::PASSWORD);

        self::assertResponseRedirects('/admin/articles');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
    }

    public function testWrongPasswordShowsGermanMessage(): void
    {
        $client = self::createClient();
        $this->logIn($client, 'falsch');

        self::assertResponseRedirects('/admin/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Benutzername oder Passwort ist falsch.');
    }

    public function testUnknownUserShowsSameMessage(): void
    {
        $client = self::createClient();
        $this->logIn($client, 'egal', 'niemand');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Benutzername oder Passwort ist falsch.');
    }

    public function testLoginWithoutTokenAndForeignOriginRejected(): void
    {
        $client = self::createClient();
        $client->request('POST', '/admin/login', [
            '_username' => AdminCredentials::USERNAME,
            '_password' => AdminCredentials::PASSWORD,
        ], server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseRedirects('/admin/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Das Formular ist abgelaufen. Bitte erneut anmelden.');
        $client->request('GET', '/admin/articles');
        self::assertResponseRedirects('/admin/login');
    }

    public function testSixthAttemptThrottled(): void
    {
        $client = self::createClient();
        // The login throttling counter lives in the kernel; a reboot would discard it.
        $client->disableReboot();
        for ($i = 0; $i < 5; ++$i) {
            $this->logIn($client, 'falsch');
        }
        $this->logIn($client, AdminCredentials::PASSWORD);

        self::assertResponseRedirects('/admin/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in');
        self::assertSelectorTextContains('.alert-danger', 'Minuten erneut versuchen.');

        $client->request('GET', '/admin/articles');
        self::assertResponseRedirects('/admin/login');
    }

    public function testLogoutViaPostRedirectsToLoginAndEndsAccess(): void
    {
        $client = self::createClient();
        $this->logIn($client, AdminCredentials::PASSWORD);
        $client->followRedirect();

        $client->submitForm('Abmelden');
        self::assertResponseRedirects('/admin/login');

        $client->request('GET', '/admin/articles');
        self::assertResponseRedirects('/admin/login');
    }

    public function testLogoutViaGetNotAllowed(): void
    {
        $client = self::createClient();
        $this->adminLogin($client);
        $client->request('GET', '/admin/logout');

        self::assertResponseStatusCodeSame(405);
    }

    private function logIn(
        KernelBrowser $client,
        string $password,
        string $user = AdminCredentials::USERNAME,
    ): void {
        $client->request('GET', '/admin/login');
        $client->submitForm('Anmelden', ['_username' => $user, '_password' => $password]);
    }
}
