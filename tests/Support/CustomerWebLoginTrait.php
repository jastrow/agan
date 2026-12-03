<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Web session as customer via the real login form (pattern of `AdminWebLoginTrait`). */
trait CustomerWebLoginTrait
{
    /** Submits the form without expecting a particular result. */
    private function submitCustomerLogin(
        KernelBrowser $client,
        string $email,
        string $password = CustomerFactory::PASSWORD,
        bool $rememberMe = false,
        string $loginPath = '/login',
    ): void {
        $client->request('GET', $loginPath);
        $values = ['_username' => $email, '_password' => $password];
        if ($rememberMe) {
            $values['_remember_me'] = true;
        }
        $client->submitForm('Anmelden', $values);
    }

    private function customerLogin(
        KernelBrowser $client,
        string $email,
        string $password = CustomerFactory::PASSWORD,
        bool $rememberMe = false,
    ): void {
        $this->submitCustomerLogin($client, $email, $password, $rememberMe);
        self::assertResponseRedirects('/');
    }
}
