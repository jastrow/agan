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

final class AccountEmailTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private ?Uuid $customerId = null;

    public function testChangeEmailSetsPendingEmailAndSendsMailToNewAddress(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->changeEmail($client, 'New@Example.com');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/account');
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('new@example.com', $mail->getTo()[0]->getAddress());
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-messages',
            'Wir haben einen Bestätigungslink an new@example.com gesendet.',
        );
        self::assertSelectorTextContains(
            '#flash-messages',
            'Bis zur Bestätigung gilt deine bisherige E-Mail-Adresse.',
        );
        self::assertSelectorTextContains('main', 'Ausstehende E-Mail: new@example.com');
        $customer = $this->customer();
        self::assertSame('max@example.com', $customer->getEmail());
        self::assertSame('new@example.com', $customer->getPendingEmail());
    }

    public function testOldEmailRemainsValidUntilVerification(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $this->changeEmail($client, 'new@example.com');
        $client->restart();

        $this->customerLogin($client, 'max@example.com');
        $client->request('GET', '/account');

        self::assertSelectorTextContains('main', 'max@example.com');
    }

    public function testVerificationLinkActivatesNewEmail(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $this->changeEmail($client, 'new@example.com');
        $link = VerificationLinkFromMail::url(self::getMailerMessage());

        $client->request('GET', $link);

        self::assertResponseRedirects('/account', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('main', 'new@example.com');
        self::assertSelectorTextNotContains('main', 'Ausstehende E-Mail');
        self::assertSame('new@example.com', $this->customer()->getEmail());
    }

    public function testWrongCurrentPasswordIsRejectedWithoutMail(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->changeEmail($client, 'new@example.com', 'falsch');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort ist falsch');
        self::assertEmailCount(0);
        self::assertNull($this->customer()->getPendingEmail());
    }

    public function testMissingCurrentPasswordIsRejected(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->changeEmail($client, 'new@example.com', '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort fehlt');
        self::assertEmailCount(0);
    }

    public function testTakenEmailIsRejected(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        CustomerFactory::new()->verified()->create(['email' => 'taken@example.com']);
        $this->customerLogin($client, 'max@example.com');

        $this->changeEmail($client, 'taken@example.com');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Diese E-Mail-Adresse ist bereits vergeben.');
        self::assertEmailCount(0);
    }

    public function testInvalidEmailIsRejected(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account/email');
        $client->submitForm('E-Mail ändern', [
            'change_email[email]' => 'keine-email',
            'change_email[currentPassword]' => CustomerFactory::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testFourthChangeWithinOneHourShowsLimitError(): void
    {
        $client = self::createClient();
        // Rate limiter state lives in the kernel's ArrayAdapter; a reboot would discard it.
        $client->disableReboot();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        foreach (['a', 'b', 'c'] as $name) {
            $this->changeEmail($client, $name . '@example.com');
            self::assertResponseStatusCodeSame(303);
        }

        $this->changeEmail($client, 'd@example.com');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Zu viele E-Mail-Änderungen. Bitte versuche es in');
        self::assertSelectorTextContains('main', 'Minuten erneut.');
        self::assertEmailCount(0);
        self::assertSame('c@example.com', $this->customer()->getPendingEmail());
    }

    public function testFormShowsLimitNotice(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account/email');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Höchstens 3 Änderungen pro Stunde.');
    }

    public function testSameEmailShowsFieldErrorWithoutMail(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->changeEmail($client, ' MAX@example.com ');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Das ist bereits deine E-Mail-Adresse.');
        self::assertEmailCount(0);
        self::assertNull($this->customer()->getPendingEmail());
    }

    private function changeEmail(
        KernelBrowser $client,
        string $email,
        string $password = CustomerFactory::PASSWORD,
    ): void {
        $client->request('GET', '/account/email');
        $client->submitForm('E-Mail ändern', [
            'change_email[email]' => $email,
            'change_email[currentPassword]' => $password,
        ]);
    }

    private function createCustomer(): Customer
    {
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerId = $customer->getId();

        return $customer;
    }

    private function customer(): Customer
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(Customer::class)->find($this->customerId)
            ?? self::fail('Customer fehlt');
    }
}
