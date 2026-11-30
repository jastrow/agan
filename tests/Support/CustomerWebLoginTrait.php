<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Web-Session als Customer über das echte Login-Formular (Muster `AdminWebLoginTrait`).
 */
trait CustomerWebLoginTrait
{
    /** Sendet das Formular ohne Erwartung an das Ergebnis. */
    private function customerAnmelden(
        KernelBrowser $client,
        string $email,
        string $passwort = CustomerFactory::PASSWORD,
        bool $angemeldetBleiben = false,
        string $loginPfad = '/login',
    ): void {
        $client->request('GET', $loginPfad);
        $werte = ['_username' => $email, '_password' => $passwort];
        if ($angemeldetBleiben) {
            $werte['_remember_me'] = true;
        }
        $client->submitForm('Anmelden', $werte);
    }

    private function customerEinloggen(
        KernelBrowser $client,
        string $email,
        string $passwort = CustomerFactory::PASSWORD,
        bool $angemeldetBleiben = false,
    ): void {
        $this->customerAnmelden($client, $email, $passwort, $angemeldetBleiben);
        self::assertResponseRedirects('/');
    }
}
