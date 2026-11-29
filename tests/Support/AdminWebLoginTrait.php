<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Web-Session als Admin über das echte Login-Formular. `loginUser()` taugt hier nicht:
 * Der Token läge auch in der Token-Ablage stateless Firewalls und verfälschte Zugriffstests auf die API.
 */
trait AdminWebLoginTrait
{
    private function adminEinloggen(KernelBrowser $client): void
    {
        $client->request('GET', '/admin/login');
        $client->submitForm('Anmelden', [
            '_username' => AdminCredentials::USERNAME,
            '_password' => AdminCredentials::PASSWORD,
        ]);
        self::assertResponseRedirects('/admin/waren');
    }
}
