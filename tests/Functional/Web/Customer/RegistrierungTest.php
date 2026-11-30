<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\VerificationLinkFromMail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class RegistrierungTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;

    private const string EMAIL = 'max.muster@example.com';
    private const string PASSWORT = 'Sicheres-Passwort-2026!';

    public function testSeiteHatDeutscheBeschriftungenUndCsrfFeld(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/registrierung');

        self::assertResponseStatusCodeSame(200);
        $labels = $crawler->filter('form label')->each(static fn ($knoten): string => trim($knoten->text()));
        $erwartet = ['E-Mail', 'Passwort', 'Passwort wiederholen', 'Anrede', 'Vorname', 'Nachname', 'Geburtstag'];
        foreach ($erwartet as $label) {
            self::assertContains($label, $labels);
        }
        self::assertSelectorExists('input[name="registrierung[_token]"][data-controller="csrf-protection"]');
    }

    public function testRegistrierungSendetMailUndLeitetAufLogin(): void
    {
        $client = self::createClient();

        $this->registrieren($client);

        self::assertResponseRedirects('/login', 303);
        CustomerFactory::repository()->assert()->count(1);
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail('Keine Mail'), 'To', self::EMAIL);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'Bestätigungsmail');
    }

    public function testRegistrierungBestaetigungLoginKompletterAblauf(): void
    {
        $client = self::createClient();
        $this->registrieren($client);
        $link = VerificationLinkFromMail::url(self::getMailerMessage());

        $client->request('GET', $link);
        self::assertResponseRedirects('/login', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'bestätigt');

        $this->customerEinloggen($client, self::EMAIL, self::PASSWORT);
    }

    public function testVergebeneEmailZeigtFeldfehler(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $this->registrieren($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Diese E-Mail-Adresse ist bereits vergeben.');
        self::assertEmailCount(0);
    }

    public function testGeloeschteEmailWirdReaktiviert(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->deleted()->create(['email' => self::EMAIL]);

        $this->registrieren($client);

        self::assertResponseRedirects('/login', 303);
        CustomerFactory::repository()->assert()->count(1);
        self::assertEmailCount(1);
    }

    public function testUngueltigeEingabenZeigenDeutscheMeldungenUnd422(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();

        $this->registrieren($client, [
            'email' => 'keine-email',
            'password' => ['first' => 'kurz', 'second' => 'kurz'],
            'firstName' => '',
            'lastName' => '',
            'birthday' => '2020-01-01',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'E-Mail ungültig');
        self::assertSelectorTextContains('form', 'Passwort muss mindestens 12 Zeichen lang sein');
        self::assertSelectorTextContains('form', 'Vorname fehlt');
        self::assertSelectorTextContains('form', 'Nachname fehlt');
        self::assertSelectorTextContains('form', 'Mindestalter 18 Jahre');
        CustomerFactory::repository()->assert()->count(0);
        self::assertEmailCount(0);
    }

    public function testFehlendeAnredeZeigtDeutscheMeldung(): void
    {
        $client = self::createClient();

        $this->registrieren($client, ['salutation' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Anrede fehlt');
    }

    public function testPasswortwiederholungFalschZeigtDeutscheMeldung(): void
    {
        $client = self::createClient();

        $this->registrieren($client, ['password' => ['first' => self::PASSWORT, 'second' => 'Anderes-Passwort-2027!']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Die Passwörter stimmen nicht überein.');
        CustomerFactory::repository()->assert()->count(0);
    }

    public function testOhneCsrfTokenDeutscheMeldung(): void
    {
        $client = self::createClient();
        $client->request('GET', '/registrierung');

        $client->request('POST', '/registrierung', ['registrierung' => [
            'email' => self::EMAIL,
            'password' => ['first' => self::PASSWORT, 'second' => self::PASSWORT],
            'salutation' => 'herr',
            'firstName' => 'Max',
            'lastName' => 'Muster',
            'birthday' => '1990-05-17',
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.');
        CustomerFactory::repository()->assert()->count(0);
    }

    public function testAngemeldetWirdAufStartseiteGeleitet(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'eingeloggt@example.com']);
        $this->customerEinloggen($client, 'eingeloggt@example.com');

        $client->request('GET', '/registrierung');

        self::assertResponseRedirects('/');
    }

    public function testVierteRegistrierungWirdGedrosselt(): void
    {
        $client = self::createClient();
        $client->disableReboot();

        for ($i = 1; $i <= 3; ++$i) {
            $this->registrieren($client, ['email' => "nutzer{$i}@example.com"]);
            self::assertResponseRedirects('/login', 303);
        }
        $this->registrieren($client, ['email' => 'nutzer4@example.com']);

        self::assertResponseStatusCodeSame(429);
        CustomerFactory::repository()->assert()->count(3);
    }

    public function testAuchUngueltigerPostZaehltFuerDasLimit(): void
    {
        $client = self::createClient();
        $client->disableReboot();

        for ($i = 1; $i <= 3; ++$i) {
            $this->registrieren($client, ['email' => 'keine-email']);
            self::assertResponseStatusCodeSame(422);
        }
        $this->registrieren($client);

        self::assertResponseStatusCodeSame(429);
    }

    /**
     * @param array<string, mixed> $ueberschreibungen
     */
    private function registrieren(KernelBrowser $client, array $ueberschreibungen = []): void
    {
        $client->request('GET', '/registrierung');
        $client->submitForm('Registrieren', [
            ...[
                'registrierung[email]' => self::EMAIL,
                'registrierung[password][first]' => self::PASSWORT,
                'registrierung[password][second]' => self::PASSWORT,
                'registrierung[salutation]' => 'herr',
                'registrierung[firstName]' => 'Max',
                'registrierung[lastName]' => 'Muster',
                'registrierung[birthday]' => '1990-05-17',
            ],
            ...$this->feldnamen($ueberschreibungen),
        ]);
    }

    /**
     * @param array<string, mixed> $werte
     *
     * @return array<string, mixed>
     */
    private function feldnamen(array $werte): array
    {
        $ergebnis = [];
        foreach ($werte as $feld => $wert) {
            if (\is_array($wert)) {
                foreach ($wert as $unterfeld => $unterwert) {
                    $ergebnis["registrierung[{$feld}][{$unterfeld}]"] = $unterwert;
                }
            } else {
                $ergebnis["registrierung[{$feld}]"] = $wert;
            }
        }

        return $ergebnis;
    }
}
