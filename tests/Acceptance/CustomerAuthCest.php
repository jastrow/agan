<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Support\AcceptanceTester;

final class CustomerAuthCest
{
    private const string PASSWORT = 'Sicheres-Passwort-2026!';

    public function registriertBestaetigtPerMailpitLinkUndMeldetSichAn(AcceptanceTester $I): void
    {
        $email = $this->eindeutigeEmail();
        $this->registrieren($I, $email);
        $I->seeCurrentUrlEquals('/login');

        $I->amOnUrl($I->grabBestaetigungsLinkFor($email));
        $I->seeCurrentUrlEquals('/login');
        $I->see('bestätigt');

        $this->anmelden($I, $email, false);
        $I->seeCurrentUrlEquals('/');
        $I->see('Max Muster', 'nav');
        $I->see('Abmelden', 'nav');
    }

    public function angemeldetBleibenHaeltLoginNachSessionVerlust(AcceptanceTester $I): void
    {
        $email = $this->eindeutigeEmail();
        $this->registrieren($I, $email);
        $I->amOnUrl($I->grabBestaetigungsLinkFor($email));
        $this->anmelden($I, $email, true);
        $I->see('Max Muster', 'nav');

        $I->seeCookie('REMEMBERME');
        // Test-Umgebung nutzt mock_file-Sessions (Cookie MOCKSESSID)
        $I->seeCookie('MOCKSESSID');
        $I->resetCookie('MOCKSESSID');
        $I->dontSeeCookie('MOCKSESSID');
        $I->amOnPage('/');
        $I->see('Max Muster', 'nav');
        $I->seeCookie('REMEMBERME');
    }

    private function eindeutigeEmail(): string
    {
        return 'acceptance-' . bin2hex(random_bytes(6)) . '@example.test';
    }

    private function registrieren(AcceptanceTester $I, string $email): void
    {
        $I->amOnPage('/registrierung');
        $I->fillField('registrierung[email]', $email);
        $I->fillField('registrierung[password][first]', self::PASSWORT);
        $I->fillField('registrierung[password][second]', self::PASSWORT);
        $I->selectOption('registrierung[salutation]', 'herr');
        $I->fillField('registrierung[firstName]', 'Max');
        $I->fillField('registrierung[lastName]', 'Muster');
        // Datumsfeld: Tastatureingabe ist browserlokal abhängig, daher Wert direkt setzen
        $I->executeJS("document.getElementById('registrierung_birthday').value = '1990-05-17';");
        $I->click('Registrieren', 'form');
        // Turbo sendet das Formular asynchron
        $I->waitForElement('#_username', 10);
    }

    private function anmelden(AcceptanceTester $I, string $email, bool $angemeldetBleiben): void
    {
        $I->amOnPage('/login');
        $I->fillField('_username', $email);
        $I->fillField('_password', self::PASSWORT);
        if ($angemeldetBleiben) {
            $I->checkOption('_remember_me');
        }
        $I->click('Anmelden', 'form');
        $I->waitForElement('nav form[action="/logout"]', 10);
    }
}
