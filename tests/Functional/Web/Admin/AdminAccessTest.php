<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AdminWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

final class AdminAccessTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AdminWebLoginTrait;
    use Factories;

    public function testArticlesWithoutLoginRedirectToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/articles');

        self::assertResponseRedirects('/admin/login');
    }

    public function testArticlesWithAdminSessionShowHeadingAndLogout(): void
    {
        $client = self::createClient();
        $this->adminLogin($client);
        $client->request('GET', '/admin/articles');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('h1');
        self::assertSelectorExists('nav form[action="/admin/logout"] button');
        self::assertSelectorTextContains('nav form[action="/admin/logout"] button', 'Abmelden');
    }

    public function testCustomerSessionGrantsNoAccess(): void
    {
        $client = self::createClient();
        $client->loginUser(CustomerFactory::createOne(), 'main');
        $client->request('GET', '/admin/articles');

        self::assertResponseRedirects('/admin/login');
    }

    public function testJwtGrantsNoAccess(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/articles', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->adminAccessToken(),
        ]);

        self::assertResponseRedirects('/admin/login');
    }

    public function testAdminWebSessionGrantsNoApiAccess(): void
    {
        $client = self::createClient();
        $this->adminLogin($client);
        $client->request('GET', '/api/v1/admin/me');

        self::assertResponseStatusCodeSame(401);
        self::assertNull($client->getResponse()->headers->getCookies()[0] ?? null);
    }
}
