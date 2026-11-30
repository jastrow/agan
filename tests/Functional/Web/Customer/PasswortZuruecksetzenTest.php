<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\ResetLinkFromMail;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PasswortZuruecksetzenTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string NEUES_PASSWORT = 'Neues-Passwort-123!';

    public function testResetAblaufMailNeuesPasswortLogin(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->linkAnfordern($client, 'max@example.com');

        $client->request('GET', $link);
        $client->followRedirect();
        $this->setzen($client, self::NEUES_PASSWORT);

        self::assertResponseRedirects('/login', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'Dein Passwort wurde geändert');

        $this->customerAnmelden($client, 'max@example.com', CustomerFactory::PASSWORD);
        self::assertResponseRedirects('/login');
        $this->customerEinloggen($client, 'max@example.com', self::NEUES_PASSWORT);
    }

    public function testTokenWirdAusUrlEntferntUndInSessionGehalten(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->linkAnfordern($client, 'max@example.com');

        $client->request('GET', $link);

        self::assertResponseRedirects('/passwort-zuruecksetzen');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="neues_passwort[password][first]"]');
    }

    public function testAufrufOhneTokenUndOhneSessionZeigtUngueltig(): void
    {
        $client = self::createClient();

        $client->request('GET', '/passwort-zuruecksetzen');

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.alert-danger', 'Der Link zum Zurücksetzen ist ungültig.');
        self::assertSelectorExists('a[href="/passwort-vergessen"]');
    }

    public function testUngueltigerTokenZeigtMeldung(): void
    {
        $client = self::createClient();
        $client->disableReboot();

        $client->request('GET', '/passwort-zuruecksetzen?token=' . str_repeat('x', 40));
        $client->followRedirect();
        $this->setzen($client, self::NEUES_PASSWORT);

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.alert-danger', 'Der Link zum Zurücksetzen ist ungültig.');
        self::assertSelectorExists('a[href="/passwort-vergessen"]');
    }

    public function testAbgelaufenerTokenZeigtMeldung(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->linkAnfordern($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();
        self::getContainer()->get('doctrine.orm.entity_manager')->getConnection()
            ->executeStatement("UPDATE reset_password_request SET expires_at = NOW() - INTERVAL '1 day'");

        $this->setzen($client, self::NEUES_PASSWORT);

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.alert-danger', 'Der Link zum Zurücksetzen ist abgelaufen.');
        self::assertSelectorExists('a[href="/passwort-vergessen"]');
    }

    public function testSchwachesPasswortZeigtFeldfehlerUndTokenBleibtGueltig(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->linkAnfordern($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();

        $this->setzen($client, 'kurz');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Passwort muss mindestens 12 Zeichen lang sein');

        $this->setzen($client, self::NEUES_PASSWORT);
        self::assertResponseRedirects('/login', 303);
    }

    public function testPasswortwiederholungFalschZeigtMeldung(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $link = $this->linkAnfordern($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();

        $client->submitForm('Passwort speichern', [
            'neues_passwort[password][first]' => self::NEUES_PASSWORT,
            'neues_passwort[password][second]' => 'Anderes-Passwort-123!',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Die Passwörter stimmen nicht überein.');
    }

    public function testAlterRememberMeCookieNachResetUngueltig(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);
        $rememberMe = $client->getCookieJar()->get('REMEMBERME') ?? self::fail('Kein REMEMBERME-Cookie');
        $cookieWert = $rememberMe->getValue();

        $link = $this->linkAnfordern($client, 'max@example.com');
        $client->request('GET', $link);
        $client->followRedirect();
        $this->setzen($client, self::NEUES_PASSWORT);
        self::assertResponseRedirects('/login', 303);

        $client->getCookieJar()->clear();
        $client->getCookieJar()->set(new Cookie('REMEMBERME', $cookieWert));
        $client->request('GET', '/');

        self::assertSelectorNotExists('nav.navbar form[action="/logout"]');
        self::assertSelectorTextNotContains('nav.navbar', 'Max Muster');
    }

    private function linkAnfordern(KernelBrowser $client, string $email): string
    {
        $client->request('GET', '/passwort-vergessen');
        $client->submitForm('Link senden', ['passwort_vergessen[email]' => $email]);
        self::assertResponseRedirects('/login', 303);

        return ResetLinkFromMail::url(self::getMailerMessage());
    }

    private function setzen(KernelBrowser $client, string $passwort): void
    {
        $client->submitForm('Passwort speichern', [
            'neues_passwort[password][first]' => $passwort,
            'neues_passwort[password][second]' => $passwort,
        ]);
    }
}
