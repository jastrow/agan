<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\ResetLinkFromMail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ForgotPasswordTest extends WebTestCase
{
    private const string MESSAGE = 'Falls ein bestätigtes Konto mit dieser E-Mail-Adresse existiert, '
        . 'haben wir eine Mail mit einem Link zum Zurücksetzen des Passworts gesendet.';

    public function testPageIsReachable(): void
    {
        $client = self::createClient();
        $client->request('GET', '/passwort-vergessen');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="passwort_vergessen[email]"]');
        self::assertSelectorExists('input[name="passwort_vergessen[_token]"][data-controller="csrf-protection"]');
    }

    public function testLoginPageLinksToForgotPassword(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertSelectorExists('a[href="/passwort-vergessen"]');
    }

    public function testVerifiedCustomerReceivesResetMail(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->submitRequest($client, 'max@example.com');

        self::assertResponseRedirects('/login', 303);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('Keine Mail');
        self::assertEmailAddressContains($mail, 'To', 'max@example.com');
        self::assertNotSame('', ResetLinkFromMail::token(self::getMailerMessage()));
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', self::MESSAGE);
    }

    #[DataProvider('noMailCases')]
    public function testUnknownEmailSameResponseWithoutMail(string $email, ?string $state): void
    {
        $client = self::createClient();
        match ($state) {
            'unbestaetigt' => CustomerFactory::new()->create(['email' => $email]),
            'geloescht' => CustomerFactory::new()->deleted()->create(['email' => $email]),
            default => null,
        };

        $this->submitRequest($client, $email);

        self::assertResponseRedirects('/login', 303);
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', self::MESSAGE);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function noMailCases(): iterable
    {
        yield 'unknown' => ['unbekannt@example.com', null];
        yield 'unverified' => ['unbestaetigt@example.com', 'unbestaetigt'];
        yield 'deleted' => ['geloescht@example.com', 'geloescht'];
    }

    public function testInvalidEmailShowsMessageAnd422(): void
    {
        $client = self::createClient();

        $this->submitRequest($client, 'keine-email');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'E-Mail ungültig');
    }

    public function testFourthRequestIsThrottled(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        for ($i = 0; $i < 3; ++$i) {
            $this->submitRequest($client, 'max@example.com');
            self::assertResponseRedirects('/login', 303);
        }
        $this->submitRequest($client, 'max@example.com');

        self::assertResponseStatusCodeSame(429);
    }

    private function submitRequest(KernelBrowser $client, string $email): void
    {
        $client->request('GET', '/passwort-vergessen');
        $client->submitForm('Link senden', ['passwort_vergessen[email]' => $email]);
    }
}
