<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Uid\Uuid;

final class AccountPasswordTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string NEW_PASSWORD = 'Ganz-Neues-Passwort-2027!';

    private ?Uuid $customerId = null;

    public function testChangePasswordRedirectsWithFlashToAccountAndStaysLoggedIn(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');

        $this->changePassword($client);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/account');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('#flash-messages', 'Passwort geändert.');
    }

    public function testAfterwardsLoginOnlyWithNewPassword(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $this->changePassword($client);
        $client->restart();

        $this->submitCustomerLogin($client, 'max@example.com');
        self::assertResponseRedirects('/login');

        $this->customerLogin($client, 'max@example.com', self::NEW_PASSWORD);
    }

    public function testWrongCurrentPasswordIsRejectedAndHashRemains(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $oldHash = $this->customer()->getPassword();

        $this->changePassword($client, current: 'falsch-falsch-falsch');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort ist falsch');
        self::assertSame($oldHash, $this->customer()->getPassword());
    }

    public function testMissingCurrentPasswordIsRejected(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $oldHash = $this->customer()->getPassword();

        $this->changePassword($client, current: '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort fehlt');
        self::assertSame($oldHash, $this->customer()->getPassword());
    }

    public function testNewPasswordViolatingRulesIsRejected(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $oldHash = $this->customer()->getPassword();

        $this->changePassword($client, newPassword: 'kurz');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Passwort muss mindestens 12 Zeichen lang sein');
        self::assertSame($oldHash, $this->customer()->getPassword());
    }

    public function testRepeatDoesNotMatch(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $oldHash = $this->customer()->getPassword();

        $this->changePassword($client, repeat: 'Etwas-Anderes-Passwort-2027!');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Die Passwörter stimmen nicht überein.');
        self::assertSame($oldHash, $this->customer()->getPassword());
    }

    public function testWithoutCsrfTokenNothingIsChanged(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $oldHash = $this->customer()->getPassword();

        $client->request('POST', '/account/password', ['change_password' => [
            'currentPassword' => CustomerFactory::PASSWORD,
            'newPassword' => ['first' => self::NEW_PASSWORD, 'second' => self::NEW_PASSWORD],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($oldHash, $this->customer()->getPassword());
    }

    public function testOtherSessionIsLoggedOutAfterPasswordChange(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->customerLogin($client, 'max@example.com');
        $firstSession = $client->getCookieJar()->all();
        $client->restart();
        $this->customerLogin($client, 'max@example.com');
        $this->changePassword($client);
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);

        foreach ($firstSession as $cookie) {
            $client->getCookieJar()->set($cookie);
        }
        $client->request('GET', '/account');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testChangePasswordIssuesNoNewRememberMeCookie(): void
    {
        $client = self::createClient();
        $this->createCustomer();
        $this->submitCustomerLogin($client, 'max@example.com', rememberMe: true);
        $this->changePassword($client);

        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->rememberMeCookie($client->getResponse()->headers->getCookies()));

        $client->followRedirect();

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->rememberMeCookie($client->getResponse()->headers->getCookies()));
    }

    /**
     * @param array<int, Cookie> $cookies
     */
    private function rememberMeCookie(array $cookies): ?Cookie
    {
        foreach ($cookies as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                continue;
            }
            if (null !== $cookie->getValue() && 'deleted' !== $cookie->getValue()) {
                return $cookie;
            }
        }

        return null;
    }

    private function changePassword(
        KernelBrowser $client,
        string $current = CustomerFactory::PASSWORD,
        string $newPassword = self::NEW_PASSWORD,
        ?string $repeat = null,
    ): void {
        $client->request('GET', '/account/password');
        $client->submitForm('Passwort ändern', [
            'change_password[currentPassword]' => $current,
            'change_password[newPassword][first]' => $newPassword,
            'change_password[newPassword][second]' => $repeat ?? $newPassword,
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
