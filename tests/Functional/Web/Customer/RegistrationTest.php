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

final class RegistrationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;

    private const string EMAIL = 'max.muster@example.com';
    private const string PASSWORD = 'Sicheres-Passwort-2026!';

    public function testPageHasGermanLabelsAndCsrfField(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/registrierung');

        self::assertResponseStatusCodeSame(200);
        $labels = $crawler->filter('form label')->each(static fn ($node): string => trim($node->text()));
        $expected = ['E-Mail', 'Passwort', 'Passwort wiederholen', 'Anrede', 'Vorname', 'Nachname', 'Geburtstag'];
        foreach ($expected as $label) {
            self::assertContains($label, $labels);
        }
        self::assertSelectorExists('input[name="registrierung[_token]"][data-controller="csrf-protection"]');
    }

    public function testRegistrationSendsMailAndRedirectsToLogin(): void
    {
        $client = self::createClient();

        $this->register($client);

        self::assertResponseRedirects('/login', 303);
        CustomerFactory::repository()->assert()->count(1);
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail('Keine Mail'), 'To', self::EMAIL);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'Bestätigungsmail');
    }

    public function testRegistrationVerificationLoginCompleteFlow(): void
    {
        $client = self::createClient();
        $this->register($client);
        $link = VerificationLinkFromMail::url(self::getMailerMessage());

        $client->request('GET', $link);
        self::assertResponseRedirects('/login', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'bestätigt');

        $this->customerLogin($client, self::EMAIL, self::PASSWORD);
    }

    public function testTakenEmailShowsFieldError(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => self::EMAIL]);

        $this->register($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Diese E-Mail-Adresse ist bereits vergeben.');
        self::assertEmailCount(0);
    }

    public function testDeletedEmailIsReactivated(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->deleted()->create(['email' => self::EMAIL]);

        $this->register($client);

        self::assertResponseRedirects('/login', 303);
        CustomerFactory::repository()->assert()->count(1);
        self::assertEmailCount(1);
    }

    public function testInvalidInputsShowGermanMessagesAnd422(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();

        $this->register($client, [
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

    public function testMissingSalutationShowsGermanMessage(): void
    {
        $client = self::createClient();

        $this->register($client, ['salutation' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Anrede fehlt');
    }

    public function testWrongPasswordRepeatShowsGermanMessage(): void
    {
        $client = self::createClient();

        $this->register($client, ['password' => ['first' => self::PASSWORD, 'second' => 'Anderes-Passwort-2027!']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Die Passwörter stimmen nicht überein.');
        CustomerFactory::repository()->assert()->count(0);
    }

    public function testWithoutCsrfTokenGermanMessage(): void
    {
        $client = self::createClient();
        $client->request('GET', '/registrierung');

        $client->request('POST', '/registrierung', ['registrierung' => [
            'email' => self::EMAIL,
            'password' => ['first' => self::PASSWORD, 'second' => self::PASSWORD],
            'salutation' => 'herr',
            'firstName' => 'Max',
            'lastName' => 'Muster',
            'birthday' => '1990-05-17',
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.');
        CustomerFactory::repository()->assert()->count(0);
    }

    public function testLoggedInIsRedirectedToHomepage(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'eingeloggt@example.com']);
        $this->customerLogin($client, 'eingeloggt@example.com');

        $client->request('GET', '/registrierung');

        self::assertResponseRedirects('/');
    }

    public function testFourthRegistrationIsThrottled(): void
    {
        $client = self::createClient();
        $client->disableReboot();

        for ($i = 1; $i <= 3; ++$i) {
            $this->register($client, ['email' => "nutzer{$i}@example.com"]);
            self::assertResponseRedirects('/login', 303);
        }
        $this->register($client, ['email' => 'nutzer4@example.com']);

        self::assertResponseStatusCodeSame(429);
        CustomerFactory::repository()->assert()->count(3);
    }

    public function testInvalidPostAlsoCountsTowardsTheLimit(): void
    {
        $client = self::createClient();
        $client->disableReboot();

        for ($i = 1; $i <= 3; ++$i) {
            $this->register($client, ['email' => 'keine-email']);
            self::assertResponseStatusCodeSame(422);
        }
        $this->register($client);

        self::assertResponseStatusCodeSame(429);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function register(KernelBrowser $client, array $overrides = []): void
    {
        $client->request('GET', '/registrierung');
        $client->submitForm('Registrieren', [
            ...[
                'registrierung[email]' => self::EMAIL,
                'registrierung[password][first]' => self::PASSWORD,
                'registrierung[password][second]' => self::PASSWORD,
                'registrierung[salutation]' => 'herr',
                'registrierung[firstName]' => 'Max',
                'registrierung[lastName]' => 'Muster',
                'registrierung[birthday]' => '1990-05-17',
            ],
            ...$this->fieldNames($overrides),
        ]);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function fieldNames(array $values): array
    {
        $result = [];
        foreach ($values as $field => $value) {
            if (\is_array($value)) {
                foreach ($value as $subfield => $subvalue) {
                    $result["registrierung[{$field}][{$subfield}]"] = $subvalue;
                }
            } else {
                $result["registrierung[{$field}]"] = $value;
            }
        }

        return $result;
    }
}
