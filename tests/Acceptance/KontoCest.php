<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AcceptanceTester;

final class KontoCest
{
    public function aendertProfilUndLoeschtKontoNachLogin(AcceptanceTester $I): void
    {
        $email = 'acceptance-' . bin2hex(random_bytes(6)) . '@example.test';
        CustomerFactory::new()->verified()->create([
            'email' => $email,
            'firstName' => 'Erika',
            'lastName' => 'Musterfrau',
        ]);

        // Geschützte Seite leitet zum Login um, danach zurück zu /konto
        $I->amOnPage('/konto');
        $I->waitForElement('#_username', 10);
        $this->anmelden($I, $email);
        $I->seeCurrentUrlEquals('/konto');
        $I->see('Mein Konto', 'h1');

        // Profil ändern
        $I->click('Profil ändern');
        $I->waitForElement('#profil_firstName', 10);
        $I->fillField('profil[firstName]', 'Neuername');
        $I->click('button[type=submit]', 'form[name=profil]');
        $I->waitForText('Neuername', 10, 'nav');
        $I->see('Neuername', 'nav');

        // Konto löschen
        $I->amOnPage('/konto');
        $I->click('Konto löschen');
        $I->waitForElement('#konto_loeschen_currentPassword', 10);
        $I->fillField('konto_loeschen[currentPassword]', CustomerFactory::PASSWORD);
        $I->checkOption('konto_loeschen[bestaetigung]');
        $I->click('button[type=submit]', 'form[name=konto_loeschen]');
        $I->waitForText('Konto gelöscht', 10);
        $I->seeCurrentUrlEquals('/');
        $I->see('Login', 'nav');
        $I->dontSee('Abmelden', 'nav');

        // Erneuter Login schlägt fehl
        $I->amOnPage('/login');
        $I->fillField('_username', $email);
        $I->fillField('_password', CustomerFactory::PASSWORD);
        $I->click('Anmelden', 'form');
        $I->waitForElement('.alert-danger', 10);
        $I->dontSeeElement('nav form[action="/logout"]');
    }

    private function anmelden(AcceptanceTester $I, string $email): void
    {
        $I->fillField('_username', $email);
        $I->fillField('_password', CustomerFactory::PASSWORD);
        $I->click('Anmelden', 'form');
        $I->waitForElement('nav form[action="/logout"]', 10);
    }
}
