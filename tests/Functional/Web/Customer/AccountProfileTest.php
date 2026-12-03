<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccountProfileTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    public function testFormIsPrefilledWithCurrentData(): void
    {
        $client = self::createClient();
        $this->customer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account/profile');

        self::assertResponseStatusCodeSame(200);
        self::assertInputValueSame('profile[firstName]', 'Max');
        self::assertInputValueSame('profile[lastName]', 'Muster');
        self::assertInputValueSame('profile[birthday]', '1990-05-17');
        self::assertSelectorExists('select[name="profile[salutation]"] option[value="mr"][selected]');
        self::assertSelectorNotExists('input[name="profile[email]"]');
    }

    public function testChangeProfileSavesAndRedirectsWithFlashToAccount(): void
    {
        $client = self::createClient();
        $id = $this->customer()->getId();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account/profile');
        $client->submitForm('Speichern', [
            'profile[salutation]' => 'ms',
            'profile[firstName]' => 'Erika',
            'profile[lastName]' => 'Beispiel',
            'profile[birthday]' => '1985-01-02',
        ]);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/account');
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages', 'Profil gespeichert.');
        $customer = self::getContainer()->get('doctrine')->getManager()->getRepository(Customer::class)->find($id);
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('Erika', $customer->getFirstName());
        self::assertSame('Beispiel', $customer->getLastName());
        self::assertSame('1985-01-02', $customer->getBirthday()->format('Y-m-d'));
        self::assertSame('ms', $customer->getSalutation()->value);
        self::assertSame('max@example.com', $customer->getEmail());
    }

    public function testEmptyFirstNameIsRejectedWith422(): void
    {
        $client = self::createClient();
        $this->customer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account/profile');
        $client->submitForm('Speichern', ['profile[firstName]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Vorname fehlt');
    }

    public function testMinorBirthdayIsRejected(): void
    {
        $client = self::createClient();
        $this->customer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account/profile');
        $birthday = (new \DateTimeImmutable('-5 years'))->format('Y-m-d');
        $client->submitForm('Speichern', ['profile[birthday]' => $birthday]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Mindestalter 18 Jahre');
    }

    public function testInvalidSalutationIsRejected(): void
    {
        $client = self::createClient();
        $this->customer();
        $this->customerLogin($client, 'max@example.com');

        $crawler = $client->request('GET', '/account/profile');
        $form = $crawler->selectButton('Speichern')->form();
        $values = $form->getPhpValues();
        $values['profile']['salutation'] = 'xyz';
        $client->request('POST', '/account/profile', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bitte eine gültige Anrede wählen.');
    }

    public function testWithoutCsrfTokenNothingIsSaved(): void
    {
        $client = self::createClient();
        $id = $this->customer()->getId();
        $this->customerLogin($client, 'max@example.com');

        $crawler = $client->request('GET', '/account/profile');
        $values = $crawler->selectButton('Speichern')->form()->getPhpValues();
        $values['profile']['firstName'] = 'Hacker';
        unset($values['profile']['_token']);
        $client->request('POST', '/account/profile', $values);

        self::assertResponseStatusCodeSame(422);
        $customer = self::getContainer()->get('doctrine')->getManager()->getRepository(Customer::class)->find($id);
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('Max', $customer->getFirstName());
    }

    public function testChangedNameAppearsInHeader(): void
    {
        $client = self::createClient();
        $this->customer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account/profile');
        $client->submitForm('Speichern', ['profile[firstName]' => 'Moritz']);
        $client->followRedirect();

        self::assertSelectorTextContains('nav.navbar', 'Moritz Muster');
    }

    private function customer(): Customer
    {
        return CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
    }
}
