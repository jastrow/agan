<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\ResetLinkFromMail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

final class ResetPasswordTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string NEW_PASSWORD = 'Neues-Passwort-123!';

    public function testResetFlowMailNewPasswordLogin(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->requestLink($client, 'max@example.com');

        $client->request('GET', $link);
        $client->followRedirect();
        $this->submitNewPassword($client, self::NEW_PASSWORD);

        self::assertResponseRedirects('/login', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages', 'Dein Passwort wurde geändert');

        $this->submitCustomerLogin($client, 'max@example.com', CustomerFactory::PASSWORD);
        self::assertResponseRedirects('/login');
        $this->customerLogin($client, 'max@example.com', self::NEW_PASSWORD);
    }

    public function testTokenIsRemovedFromUrlAndKeptInSession(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->requestLink($client, 'max@example.com');

        $client->request('GET', $link);

        self::assertResponseRedirects('/reset-password');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="reset_password[password][first]"]');
    }

    public function testVisitWithoutTokenAndWithoutSessionShowsInvalid(): void
    {
        $client = self::createClient();

        $client->request('GET', '/reset-password');

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.alert-danger', 'Der Link zum Zurücksetzen ist ungültig.');
        self::assertSelectorExists('a[href="/forgot-password"]');
    }

    public function testInvalidTokenShowsMessage(): void
    {
        $client = self::createClient();
        $client->disableReboot();

        $client->request('GET', '/reset-password?token=' . str_repeat('x', 40));
        $client->followRedirect();
        $this->submitNewPassword($client, self::NEW_PASSWORD);

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.alert-danger', 'Der Link zum Zurücksetzen ist ungültig.');
        self::assertSelectorExists('a[href="/forgot-password"]');
    }

    public function testExpiredTokenShowsMessage(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->requestLink($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();
        self::getContainer()->get('doctrine.orm.entity_manager')->getConnection()
            ->executeStatement("UPDATE reset_password_request SET expires_at = NOW() - INTERVAL '1 day'");

        $this->submitNewPassword($client, self::NEW_PASSWORD);

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.alert-danger', 'Der Link zum Zurücksetzen ist abgelaufen.');
        self::assertSelectorExists('a[href="/forgot-password"]');
    }

    public function testWeakPasswordShowsFieldErrorAndTokenRemainsValid(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->requestLink($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();

        $this->submitNewPassword($client, 'kurz');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Passwort muss mindestens 12 Zeichen lang sein');

        $this->submitNewPassword($client, self::NEW_PASSWORD);
        self::assertResponseRedirects('/login', 303);
    }

    public function testWrongPasswordRepeatShowsMessage(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->requestLink($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();

        $client->submitForm('Passwort speichern', [
            'reset_password[password][first]' => self::NEW_PASSWORD,
            'reset_password[password][second]' => 'Anderes-Passwort-123!',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Die Passwörter stimmen nicht überein.');
    }

    public function testOldRememberMeCookieInvalidAfterReset(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
        $this->submitCustomerLogin($client, 'max@example.com', rememberMe: true);
        $rememberMe = $client->getCookieJar()->get('REMEMBERME') ?? self::fail('Kein REMEMBERME-Cookie');
        $cookieValue = $rememberMe->getValue();

        $link = $this->requestLink($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();
        $this->submitNewPassword($client, self::NEW_PASSWORD);
        self::assertResponseRedirects('/login', 303);

        $client->getCookieJar()->clear();
        $client->getCookieJar()->set(new Cookie('REMEMBERME', $cookieValue));
        $client->request('GET', '/');

        self::assertSelectorNotExists('nav.navbar form[action="/logout"]');
        self::assertSelectorTextNotContains('nav.navbar', 'Max Muster');
    }

    private function requestLink(KernelBrowser $client, string $email): string
    {
        $client->request('GET', '/forgot-password');
        $client->submitForm('Link senden', ['forgot_password[email]' => $email]);
        self::assertResponseRedirects('/login', 303);

        return ResetLinkFromMail::url(self::getMailerMessage());
    }

    private function submitNewPassword(KernelBrowser $client, string $password): void
    {
        $client->submitForm('Passwort speichern', [
            'reset_password[password][first]' => $password,
            'reset_password[password][second]' => $password,
        ]);
    }
}
