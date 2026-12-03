<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string MESSAGE = 'E-Mail oder Passwort ist falsch.';

    public function testLoginPageHasGermanLabels(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('label[for="_username"]', 'E-Mail');
        self::assertSelectorExists('input[name="_password"]');
        self::assertSelectorExists('input[type="checkbox"][name="_remember_me"]');
        self::assertSelectorExists('input[name="_csrf_token"][data-controller="csrf-protection"]');
        self::assertSelectorNotExists('input[name="_target_path"]');
    }

    public function testLoginPageLinksToRegistrationAndResend(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertSelectorExists('main a[href="/registration"]');
        self::assertSelectorExists('main a[href="/registration/resend-verification"]');
    }

    public function testLoginWithVerifiedCustomerRedirectsToHomepage(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->customerLogin($client, 'max@example.com');
    }

    public function testLoginRedirectsToTargetFromHeaderLink(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $crawler = $client->request('GET', '/cart');
        $link = $crawler->filter('nav a[href^="/login"]');
        self::assertCount(1, $link);
        self::assertSame('/login?target=/cart', $link->attr('href'));

        $client->click($link->link());
        $client->submitForm('Anmelden', ['_username' => 'max@example.com', '_password' => CustomerFactory::PASSWORD]);

        self::assertResponseRedirects('/cart');
    }

    public function testForeignTargetLeadsToHomepage(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->submitCustomerLogin(
            $client,
            'max@example.com',
            loginPath: '/login?target=' . urlencode('//evil.example/'),
        );

        self::assertResponseRedirects('/');
    }

    public function testWrongPasswordShowsGermanMessage(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $this->submitCustomerLogin($client, 'max@example.com', 'falsch');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MESSAGE);
        self::assertSelectorNotExists('nav a[href="/logout"]');
    }

    public function testUnknownEmailShowsSameMessage(): void
    {
        $client = self::createClient();

        $this->submitCustomerLogin($client, 'nobody@example.com');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MESSAGE);
    }

    public function testUnverifiedCustomerRejectedWithSameMessage(): void
    {
        $client = self::createClient();
        CustomerFactory::createOne(['email' => 'new@example.com']);

        $this->submitCustomerLogin($client, 'new@example.com');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MESSAGE);
    }

    public function testDeletedCustomerRejected(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->deleted()->create(['email' => 'gone@example.com']);

        $this->submitCustomerLogin($client, 'gone@example.com');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::MESSAGE);
    }

    public function testLoginWithoutCsrfTokenRejected(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);

        $client->request('POST', '/login', [
            '_username' => 'max@example.com',
            '_password' => CustomerFactory::PASSWORD,
        ], server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Das Formular ist abgelaufen. Bitte erneut anmelden.');
        self::assertSelectorNotExists('nav a[href="/logout"]');
    }

    public function testSixthAttemptThrottled(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        // The login throttling counter lives in the kernel; a reboot would discard it.
        $client->disableReboot();
        for ($i = 0; $i < 5; ++$i) {
            $this->submitCustomerLogin($client, 'max@example.com', 'falsch');
        }
        $this->submitCustomerLogin($client, 'max@example.com');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in');
        self::assertSelectorTextContains('.alert-danger', 'Minuten erneut versuchen.');
    }

    public function testLoggedInVisitOfLoginRedirectsToHomepage(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/login');

        self::assertResponseRedirects('/');
    }
}
