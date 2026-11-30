<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\VerificationLinkFromMail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class BestaetigungErneutSendenTest extends WebTestCase
{
    private const string MELDUNG = 'Falls ein unbestätigtes Konto mit dieser E-Mail-Adresse existiert, '
        . 'haben wir eine Bestätigungsmail gesendet.';

    public function testSeiteIstErreichbar(): void
    {
        $client = self::createClient();
        $client->request('GET', '/registrierung/bestaetigung-erneut-senden');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="bestaetigung_erneut_senden[email]"]');
        self::assertSelectorExists(
            'input[name="bestaetigung_erneut_senden[_token]"][data-controller="csrf-protection"]',
        );
    }

    public function testUnbestaetigteEmailErhaeltNeueMail(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->create(['email' => 'neu@example.com']);

        $this->anfordern($client, 'neu@example.com');

        self::assertResponseRedirects('/login', 303);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('Keine Mail');
        self::assertEmailAddressContains($mail, 'To', 'neu@example.com');
        self::assertNotSame('', VerificationLinkFromMail::url(self::getMailerMessage()));
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', self::MELDUNG);
    }

    #[DataProvider('keineMailFaelle')]
    public function testAndereFaelleGleicheAntwortOhneMail(string $email, ?string $zustand): void
    {
        $client = self::createClient();
        match ($zustand) {
            'bestaetigt' => CustomerFactory::new()->verified()->create(['email' => $email]),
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
        yield 'bestätigt' => ['bestaetigt@example.com', 'bestaetigt'];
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
        CustomerFactory::new()->create(['email' => 'neu@example.com']);

        for ($i = 0; $i < 3; ++$i) {
            $this->anfordern($client, 'neu@example.com');
            self::assertResponseRedirects('/login', 303);
        }
        $this->anfordern($client, 'neu@example.com');

        self::assertResponseStatusCodeSame(429);
    }

    private function anfordern(KernelBrowser $client, string $email): void
    {
        $client->request('GET', '/registrierung/bestaetigung-erneut-senden');
        $client->submitForm('Bestätigungsmail senden', ['bestaetigung_erneut_senden[email]' => $email]);
    }
}
