<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\VerificationLinkFromMail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;

final class KontoEmailTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private ?Uuid $kundenId = null;

    public function testEmailAendernSetztAusstehendeEmailUndSendetMailAnNeueAdresse(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->emailAendern($client, 'Neu@Example.com');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/konto');
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('neu@example.com', $mail->getTo()[0]->getAddress());
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen',
            'Wir haben einen Bestätigungslink an neu@example.com gesendet.',
        );
        self::assertSelectorTextContains(
            '#flash-meldungen',
            'Bis zur Bestätigung gilt deine bisherige E-Mail-Adresse.',
        );
        self::assertSelectorTextContains('main', 'Ausstehende E-Mail: neu@example.com');
        $customer = $this->customer();
        self::assertSame('max@example.com', $customer->getEmail());
        self::assertSame('neu@example.com', $customer->getPendingEmail());
    }

    public function testAlteEmailGiltBisZurBestaetigung(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $this->emailAendern($client, 'neu@example.com');
        $client->restart();

        $this->customerEinloggen($client, 'max@example.com');
        $client->request('GET', '/konto');

        self::assertSelectorTextContains('main', 'max@example.com');
    }

    public function testBestaetigungslinkAktiviertNeueEmail(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $this->emailAendern($client, 'neu@example.com');
        $link = VerificationLinkFromMail::url(self::getMailerMessage());

        $client->request('GET', $link);

        self::assertResponseRedirects('/konto', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('main', 'neu@example.com');
        self::assertSelectorTextNotContains('main', 'Ausstehende E-Mail');
        self::assertSame('neu@example.com', $this->customer()->getEmail());
    }

    public function testFalschesAktuellesPasswortWirdAbgelehntOhneMail(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->emailAendern($client, 'neu@example.com', 'falsch');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort ist falsch');
        self::assertEmailCount(0);
        self::assertNull($this->customer()->getPendingEmail());
    }

    public function testFehlendesAktuellesPasswortWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->emailAendern($client, 'neu@example.com', '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort fehlt');
        self::assertEmailCount(0);
    }

    public function testVergebeneEmailWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        CustomerFactory::new()->verified()->create(['email' => 'vergeben@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        $this->emailAendern($client, 'vergeben@example.com');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Diese E-Mail-Adresse ist bereits vergeben.');
        self::assertEmailCount(0);
    }

    public function testUngueltigeEmailWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/email');
        $client->submitForm('E-Mail ändern', [
            'email_aendern[email]' => 'keine-email',
            'email_aendern[currentPassword]' => CustomerFactory::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testViertesAendernInnerhalbEinerStundeZeigtLimitFehler(): void
    {
        $client = self::createClient();
        // Rate-Limiter-Zustand liegt im ArrayAdapter des Kernels; ein Reboot würde ihn verwerfen.
        $client->disableReboot();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        foreach (['a', 'b', 'c'] as $name) {
            $this->emailAendern($client, $name . '@example.com');
            self::assertResponseStatusCodeSame(303);
        }

        $this->emailAendern($client, 'd@example.com');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Zu viele E-Mail-Änderungen. Bitte versuche es in');
        self::assertSelectorTextContains('main', 'Minuten erneut.');
        self::assertEmailCount(0);
        self::assertSame('c@example.com', $this->customer()->getPendingEmail());
    }

    public function testFormularZeigtLimitHinweis(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/email');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Höchstens 3 Änderungen pro Stunde.');
    }

    public function testGleicheEmailZeigtFeldfehlerOhneMail(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->emailAendern($client, ' MAX@example.com ');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Das ist bereits deine E-Mail-Adresse.');
        self::assertEmailCount(0);
        self::assertNull($this->customer()->getPendingEmail());
    }

    private function emailAendern(
        KernelBrowser $client,
        string $email,
        string $passwort = CustomerFactory::PASSWORD,
    ): void {
        $client->request('GET', '/konto/email');
        $client->submitForm('E-Mail ändern', [
            'email_aendern[email]' => $email,
            'email_aendern[currentPassword]' => $passwort,
        ]);
    }

    private function kunde(): Customer
    {
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->kundenId = $customer->getId();

        return $customer;
    }

    private function customer(): Customer
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(Customer::class)->find($this->kundenId)
            ?? self::fail('Customer fehlt');
    }
}
