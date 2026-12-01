<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\AcceptanceTester;

final class GastWarenkorbLoginBestellungCest
{
    public function gastWarenkorbWirdNachLoginBestellt(AcceptanceTester $I): void
    {
        $email = 'acceptance-' . bin2hex(random_bytes(6)) . '@example.test';
        CustomerFactory::new()->verified()->create(['email' => $email]);
        $ware = WareFactory::createOne();
        $selektor = '#ware-' . $ware->getId()->toRfc4122();
        $badge = '#warenkorb-badge .badge';

        // Gast legt Ware in den Warenkorb (Turbo-Stream aktualisiert das Badge)
        $I->amOnPage('/');
        $I->click('In den Warenkorb', $selektor);
        $I->waitForText('1', 10, $badge);

        // Login übernimmt den Gast-Warenkorb
        $I->amOnPage('/login');
        $I->fillField('_username', $email);
        $I->fillField('_password', CustomerFactory::PASSWORD);
        $I->click('Anmelden', 'form');
        $I->waitForElement('nav form[action="/logout"]', 10);
        $I->waitForText('1', 10, $badge);

        $I->amOnPage('/warenkorb');
        $I->see($ware->getHersteller()->getName());

        // Bestellung starten und verbindlich abschließen
        $I->click('Bestellen', 'form.bestellen');
        $I->waitForText('Gesperrt bis', 10);
        $I->click('Verbindlich bestellen');
        $I->waitForText('Bestellung abgeschlossen', 10, 'h1');
        $I->waitForText('0', 10, $badge);
    }
}
