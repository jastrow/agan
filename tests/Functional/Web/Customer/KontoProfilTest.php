<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class KontoProfilTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    public function testFormularIstMitAktuellenDatenVorbelegt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/profil');

        self::assertResponseStatusCodeSame(200);
        self::assertInputValueSame('profil[firstName]', 'Max');
        self::assertInputValueSame('profil[lastName]', 'Muster');
        self::assertInputValueSame('profil[birthday]', '1990-05-17');
        self::assertSelectorExists('select[name="profil[salutation]"] option[value="herr"][selected]');
        self::assertSelectorNotExists('input[name="profil[email]"]');
    }

    public function testProfilAendernSpeichertUndLeitetMitFlashAufKonto(): void
    {
        $client = self::createClient();
        $id = $this->kunde()->getId();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/profil');
        $client->submitForm('Speichern', [
            'profil[salutation]' => 'frau',
            'profil[firstName]' => 'Erika',
            'profil[lastName]' => 'Beispiel',
            'profil[birthday]' => '1985-01-02',
        ]);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/konto');
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'Profil gespeichert.');
        $customer = self::getContainer()->get('doctrine')->getManager()->getRepository(Customer::class)->find($id);
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('Erika', $customer->getFirstName());
        self::assertSame('Beispiel', $customer->getLastName());
        self::assertSame('1985-01-02', $customer->getBirthday()->format('Y-m-d'));
        self::assertSame('frau', $customer->getSalutation()->value);
        self::assertSame('max@example.com', $customer->getEmail());
    }

    public function testLeererVornameWirdMit422Abgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/profil');
        $client->submitForm('Speichern', ['profil[firstName]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Vorname fehlt');
    }

    public function testMinderjaehrigerGeburtstagWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/profil');
        $client->submitForm('Speichern', ['profil[birthday]' => (new \DateTimeImmutable('-5 years'))->format('Y-m-d')]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Mindestalter 18 Jahre');
    }

    public function testUngueltigeAnredeWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $crawler = $client->request('GET', '/konto/profil');
        $formular = $crawler->selectButton('Speichern')->form();
        $werte = $formular->getPhpValues();
        $werte['profil']['salutation'] = 'xyz';
        $client->request('POST', '/konto/profil', $werte);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bitte eine gültige Anrede wählen.');
    }

    public function testOhneCsrfTokenWirdNichtGespeichert(): void
    {
        $client = self::createClient();
        $id = $this->kunde()->getId();
        $this->customerEinloggen($client, 'max@example.com');

        $crawler = $client->request('GET', '/konto/profil');
        $werte = $crawler->selectButton('Speichern')->form()->getPhpValues();
        $werte['profil']['firstName'] = 'Hacker';
        unset($werte['profil']['_token']);
        $client->request('POST', '/konto/profil', $werte);

        self::assertResponseStatusCodeSame(422);
        $customer = self::getContainer()->get('doctrine')->getManager()->getRepository(Customer::class)->find($id);
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('Max', $customer->getFirstName());
    }

    public function testGeaenderterNameErscheintImHeader(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/profil');
        $client->submitForm('Speichern', ['profil[firstName]' => 'Moritz']);
        $client->followRedirect();

        self::assertSelectorTextContains('nav.navbar', 'Moritz Muster');
    }

    private function kunde(): Customer
    {
        return CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
    }
}
