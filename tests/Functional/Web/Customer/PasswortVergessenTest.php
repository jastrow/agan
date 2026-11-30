<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\ResetLinkFromMail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PasswortVergessenTest extends WebTestCase
{
    private const string MELDUNG = 'Falls ein bestätigtes Konto mit dieser E-Mail-Adresse existiert, '
        . 'haben wir eine Mail mit einem Link zum Zurücksetzen des Passworts gesendet.';

    public function testSeiteIstErreichbar(): void
    {
        $client = self::createClient();
        $client->request('GET', '/passwort-vergessen');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="passwort_vergessen[email]"]');
        self::assertSelectorExists('input[name="passwort_vergessen[_token]"][data-controller="csrf-protection"]');
    }

    public function testLoginSeiteVerlinktPasswortVergessen(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertSelectorExists('a[href="/passwort-vergessen"]');
    }

    public function testBestaetigterCustomerErhaeltResetMail(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->anfordern($client, 'max@example.com');

        self::assertResponseRedirects('/login', 303);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('Keine Mail');
        self::assertEmailAddressContains($mail, 'To', 'max@example.com');
        self::assertNotSame('', ResetLinkFromMail::token(self::getMailerMessage()));
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', self::MELDUNG);
    }

    #[DataProvider('keineMailFaelle')]
    public function testUnbekannteEmailGleicheAntwortOhneMail(string $email, ?string $zustand): void
    {
        $client = self::createClient();
        match ($zustand) {
            'unbestaetigt' => CustomerFactory::new()->create(['email' => $email]),
            'geloescht' => CustomerFactory::new()->deleted()->create(['email' => $email]),
            default => null,
        };

        $this->anfordern($client, $email);

        self::assertResponseRedirects('/login', 303);
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', self::MELDUNG);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function keineMailFaelle(): iterable
    {
        yield 'unbekannt' => ['unbekannt@example.com', null];
        yield 'unbestätigt' => ['unbestaetigt@example.com', 'unbestaetigt'];
        yield 'gelöscht' => ['geloescht@example.com', 'geloescht'];
    }

    public function testUngueltigeEmailZeigtMeldungUnd422(): void
    {
        $client = self::createClient();

        $this->anfordern($client, 'keine-email');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'E-Mail ungültig');
    }

    public function testViertesAnfordernGedrosselt(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        for ($i = 0; $i < 3; ++$i) {
            $this->anfordern($client, 'max@example.com');
            self::assertResponseRedirects('/login', 303);
        }
        $this->anfordern($client, 'max@example.com');

        self::assertResponseStatusCodeSame(429);
    }

    private function anfordern(KernelBrowser $client, string $email): void
    {
        $client->request('GET', '/passwort-vergessen');
        $client->submitForm('Link senden', ['passwort_vergessen[email]' => $email]);
    }
}
