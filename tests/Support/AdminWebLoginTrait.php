<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Web session as admin via the real login form. `loginUser()` does not work here:
 * the token would also sit in the token storage of stateless firewalls and distort access tests on the API.
 */
trait AdminWebLoginTrait
{
    private function adminLogin(KernelBrowser $client): void
    {
        $client->request('GET', '/admin/login');
        $client->submitForm('Anmelden', [
            '_username' => AdminCredentials::USERNAME,
            '_password' => AdminCredentials::PASSWORD,
        ]);
        self::assertResponseRedirects('/admin/articles');
    }
}
