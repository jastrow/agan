<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AdminWebLoginTrait;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LayoutTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use CustomerWebLoginTrait;

    public function testNavbarContainsShopAndAdminLink(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('nav.navbar a[href="/"]');
        self::assertSelectorExists('nav.navbar a[href="/admin/articles"]');
        self::assertSelectorExists('main.container');
    }

    public function testFlashContainerIsPresentAndEmpty(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertSelectorExists('#flash-messages');
        self::assertCount(0, $crawler->filter('#flash-messages .alert'));
    }

    public function testNoCartCheckoutOrCustomerLoginLink(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        foreach (['/checkout', '/customer'] as $part) {
            self::assertCount(0, $crawler->filter(sprintf('nav a[href^="%s"]', $part)), $part);
        }
    }

    public function testNavbarContainsCartLinkWithBadge(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertSelectorExists('nav.navbar a[href="/cart"]');
        self::assertSelectorTextSame('nav.navbar a[href="/cart"] #cart-badge .badge', '0');
    }

    public function testNavHasAriaLabelAndBadgeVisuallyHiddenText(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertSelectorExists('nav.navbar[aria-label="Hauptnavigation"]');
        self::assertSelectorTextSame('#cart-badge .visually-hidden', 'Artikel im Warenkorb');
    }

    public function testFlashWrapperAppearsExactlyOnce(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('#flash-messages.container'));
    }

    public function testGuestSeesLoginAndRegister(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertSelectorTextContains('nav.navbar a[href^="/login"]', 'Login');
        self::assertSelectorTextContains('nav.navbar a[href="/registration"]', 'Registrieren');
        self::assertSelectorNotExists('nav.navbar form[action="/logout"]');
    }

    public function testCustomerSeesFirstAndLastNameAndLogout(): void
    {
        $client = static::createClient();
        CustomerFactory::new()->verified()->create([
            'email' => 'max@example.com',
            'firstName' => 'Max',
            'lastName' => 'Muster',
        ]);
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/');

        self::assertSelectorTextContains('nav.navbar', 'Max Muster');
        self::assertSelectorExists(
            'nav.navbar form[action="/logout"] input[name="_csrf_token"][data-controller="csrf-protection"]',
        );
        self::assertSelectorNotExists('nav.navbar a[href^="/login"]');
        self::assertSelectorNotExists('nav.navbar a[href="/registration"]');
    }

    public function testMyAccountLinkOnlyForLoggedIn(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');
        self::assertSelectorNotExists('nav.navbar a[href="/account"]');

        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');
        $client->request('GET', '/');

        self::assertSelectorTextContains('nav.navbar a[href="/account"]', 'Mein Konto');
    }

    public function testAdminLayoutShowsNoCustomerLinks(): void
    {
        $client = static::createClient();
        $this->adminLogin($client);

        $client->request('GET', '/admin/articles');

        self::assertSelectorExists('nav.navbar form[action="/admin/logout"]');
        self::assertSelectorNotExists('nav.navbar a[href^="/login"]');
        self::assertSelectorNotExists('nav.navbar form[action="/logout"]');
    }
}
