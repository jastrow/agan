<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Support\AcceptanceTester;

final class CustomerAuthCest
{
    private const string PASSWORD = 'Sicheres-Passwort-2026!';

    public function registersConfirmsViaMailpitLinkAndLogsIn(AcceptanceTester $I): void
    {
        $email = $this->uniqueEmail();
        $this->register($I, $email);
        $I->seeCurrentUrlEquals('/login');

        $I->amOnUrl($I->grabVerificationLinkFor($email));
        $I->seeCurrentUrlEquals('/login');
        $I->see('bestätigt');

        $this->login($I, $email, false);
        $I->seeCurrentUrlEquals('/');
        $I->see('Max Muster', 'nav');
        $I->see('Abmelden', 'nav');
    }

    public function rememberMeKeepsLoginAfterSessionLoss(AcceptanceTester $I): void
    {
        $email = $this->uniqueEmail();
        $this->register($I, $email);
        $I->amOnUrl($I->grabVerificationLinkFor($email));
        $this->login($I, $email, true);
        $I->see('Max Muster', 'nav');

        $I->seeCookie('REMEMBERME');
        // Test environment uses mock_file sessions (cookie MOCKSESSID)
        $I->seeCookie('MOCKSESSID');
        $I->resetCookie('MOCKSESSID');
        $I->dontSeeCookie('MOCKSESSID');
        $I->amOnPage('/');
        $I->see('Max Muster', 'nav');
        $I->seeCookie('REMEMBERME');
    }

    private function uniqueEmail(): string
    {
        return 'acceptance-' . bin2hex(random_bytes(6)) . '@example.test';
    }

    private function register(AcceptanceTester $I, string $email): void
    {
        $I->amOnPage('/registrierung');
        $I->fillField('registrierung[email]', $email);
        $I->fillField('registrierung[password][first]', self::PASSWORD);
        $I->fillField('registrierung[password][second]', self::PASSWORD);
        $I->selectOption('registrierung[salutation]', 'herr');
        $I->fillField('registrierung[firstName]', 'Max');
        $I->fillField('registrierung[lastName]', 'Muster');
        // Date field: keyboard input depends on the browser locale, so set the value directly
        $I->executeJS("document.getElementById('registrierung_birthday').value = '1990-05-17';");
        $I->click('Registrieren', 'form');
        // Turbo submits the form asynchronously
        $I->waitForElement('#_username', 10);
    }

    private function login(AcceptanceTester $I, string $email, bool $rememberMe): void
    {
        $I->amOnPage('/login');
        $I->fillField('_username', $email);
        $I->fillField('_password', self::PASSWORD);
        if ($rememberMe) {
            $I->checkOption('_remember_me');
        }
        $I->click('Anmelden', 'form');
        $I->waitForElement('nav form[action="/logout"]', 10);
    }
}
