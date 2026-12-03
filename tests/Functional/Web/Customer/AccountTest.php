<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccountTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    public function testAccountWithoutLoginRedirectsToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/account');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testAfterLoginRedirectedToOriginallyRequestedAccount(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $client->request('GET', '/account');
        $client->followRedirect();
        $client->submitForm('Anmelden', ['_username' => 'max@example.com', '_password' => CustomerFactory::PASSWORD]);

        self::assertResponseRedirects('http://localhost/account');
    }

    public function testAccountShowsProfileOfLoggedInCustomer(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Herr');
        self::assertSelectorTextContains('main', 'Max');
        self::assertSelectorTextContains('main', 'Muster');
        self::assertSelectorTextContains('main', '17.05.1990');
        self::assertSelectorTextContains('main', 'max@example.com');
        self::assertSelectorExists('main a[href="/account/profile"]');
        self::assertSelectorExists('main a[href="/account/email"]');
        self::assertSelectorTextContains('main a[href="/account/email"]', 'E-Mail ändern');
        self::assertSelectorTextContains('main a[href="/account/password"]', 'Passwort ändern');
        self::assertSelectorTextContains('main a[href="/account/delete"]', 'Konto löschen');
    }

    public function testAccountShowsPendingEmail(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->withPendingEmail('new@example.com')
            ->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account');

        self::assertSelectorTextContains('main', 'Ausstehende E-Mail: new@example.com (Bestätigung offen)');
    }

    public function testAccountWithoutPendingEmailShowsNoNotice(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/account');

        self::assertSelectorTextNotContains('main', 'Ausstehende E-Mail');
    }

    public function testAccountReachableViaRememberMe(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com', 'firstName' => 'Max']);
        $this->submitCustomerLogin($client, 'max@example.com', rememberMe: true);

        $client->getCookieJar()->expire('MOCKSESSID');
        $client->request('GET', '/account');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'max@example.com');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function subpages(): iterable
    {
        yield 'profil' => ['/account/profile'];
        yield 'email' => ['/account/email'];
        yield 'passwort' => ['/account/password'];
        yield 'loeschen' => ['/account/delete'];
    }

    #[DataProvider('subpages')]
    public function testSubpagesWithoutLoginRedirectToLogin(string $path): void
    {
        $client = self::createClient();

        foreach (['GET', 'POST'] as $method) {
            $client->request($method, $path);
            self::assertResponseRedirects('http://localhost/login', null, $method . ' ' . $path);
        }
    }
}
