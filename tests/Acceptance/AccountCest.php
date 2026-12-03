<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AcceptanceTester;

final class AccountCest
{
    public function changesProfileAndDeletesAccountAfterLogin(AcceptanceTester $I): void
    {
        $email = 'acceptance-' . bin2hex(random_bytes(6)) . '@example.test';
        CustomerFactory::new()->verified()->create([
            'email' => $email,
            'firstName' => 'Erika',
            'lastName' => 'Musterfrau',
        ]);

        // Protected page redirects to login, then back to /account
        $I->amOnPage('/account');
        $I->waitForElement('#_username', 10);
        $this->login($I, $email);
        $I->seeCurrentUrlEquals('/account');
        $I->see('Mein Konto', 'h1');

        // Change profile
        $I->click('Profil ändern');
        $I->waitForElement('#profile_firstName', 10);
        $I->fillField('profile[firstName]', 'Neuername');
        $I->click('button[type=submit]', 'form[name=profile]');
        $I->waitForText('Neuername', 10, 'nav');
        $I->see('Neuername', 'nav');

        // Delete account
        $I->amOnPage('/account');
        $I->click('Konto löschen');
        $I->waitForElement('#delete_account_currentPassword', 10);
        $I->fillField('delete_account[currentPassword]', CustomerFactory::PASSWORD);
        $I->checkOption('delete_account[confirmed]');
        $I->click('button[type=submit]', 'form[name=delete_account]');
        $I->waitForText('Konto gelöscht', 10);
        $I->seeCurrentUrlEquals('/');
        $I->see('Login', 'nav');
        $I->dontSee('Abmelden', 'nav');

        // Login again fails
        $I->amOnPage('/login');
        $I->fillField('_username', $email);
        $I->fillField('_password', CustomerFactory::PASSWORD);
        $I->click('Anmelden', 'form');
        $I->waitForElement('.alert-danger', 10);
        $I->dontSeeElement('nav form[action="/logout"]');
    }

    private function login(AcceptanceTester $I, string $email): void
    {
        $I->fillField('_username', $email);
        $I->fillField('_password', CustomerFactory::PASSWORD);
        $I->click('Anmelden', 'form');
        $I->waitForElement('nav form[action="/logout"]', 10);
    }
}
