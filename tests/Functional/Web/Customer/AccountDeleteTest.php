<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Uid\Uuid;

final class AccountDeleteTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private ?Uuid $customerId = null;

    public function testFormShowsNoticeAndDeleteButton(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/konto/loeschen');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('main button.btn-danger');
        self::assertSelectorTextContains('main', 'Warenkorb');
    }

    public function testWrongPasswordIsRejectedAndAccountRemains(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->delete($client, password: 'falsch-falsch-falsch');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort ist falsch');
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testMissingPasswordIsRejected(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->delete($client, password: '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort fehlt');
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testWithoutCheckboxIsRejected(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->delete($client, confirmed: false);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bitte bestätige');
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testWithoutCsrfTokenNothingIsDeleted(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $client->request('POST', '/konto/loeschen', ['konto_loeschen' => [
            'currentPassword' => CustomerFactory::PASSWORD,
            'bestaetigung' => '1',
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testDeletionLogsOutAndRedirectsWithFlashToHomepage(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->delete($client);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/');
        self::assertTrue($this->customer()->isDeleted());
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'Konto gelöscht.');
        self::assertSelectorExists('a.nav-link[href^="/login"]');
    }

    public function testDeletionRemovesRememberMeCookie(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->submitCustomerLogin($client, 'max@example.com', rememberMe: true);
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));

        $this->delete($client);

        $deleted = false;
        foreach ($client->getResponse()->headers->getCookies() as $cookie) {
            if ('REMEMBERME' === $cookie->getName()) {
                $deleted = $cookie->getExpiresTime() < time() || null === $cookie->getValue();
            }
        }
        self::assertTrue($deleted, 'Antwort muss das REMEMBERME-Cookie löschen.');
    }

    public function testAccountIsNotReachableAfterDeletion(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $this->delete($client);

        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLoginAfterDeletionNotPossible(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $this->delete($client);
        $client->restart();

        $this->submitCustomerLogin($client, 'max@example.com');

        self::assertResponseRedirects('/login');
    }

    public function testOtherSessionIsLoggedOutAfterDeletion(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $firstSession = $client->getCookieJar()->all();
        $client->restart();
        $this->customerLogin($client, 'max@example.com');
        $this->delete($client);

        $client->restart();
        foreach ($firstSession as $cookie) {
            $client->getCookieJar()->set($cookie);
        }
        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testRememberMeAfterDeletionDoesNotLogIn(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->submitCustomerLogin($client, 'max@example.com', rememberMe: true);
        $cookie = $client->getCookieJar()->get('REMEMBERME') ?? self::fail('REMEMBERME fehlt');
        $this->delete($client);
        $client->restart();
        $client->getCookieJar()->set($cookie);

        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    private function delete(
        KernelBrowser $client,
        string $password = CustomerFactory::PASSWORD,
        bool $confirmed = true,
    ): void {
        $client->request('GET', '/konto/loeschen');
        $values = ['konto_loeschen[currentPassword]' => $password];
        $form = $client->getCrawler()->selectButton('Konto endgültig löschen')->form($values);
        if ($confirmed) {
            $field = $form['konto_loeschen[bestaetigung]'];
            \assert($field instanceof ChoiceFormField);
            $field->tick();
        }
        $client->submit($form);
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
