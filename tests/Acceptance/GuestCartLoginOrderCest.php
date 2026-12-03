<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\AcceptanceTester;

final class GuestCartLoginOrderCest
{
    public function guestCartIsOrderedAfterLogin(AcceptanceTester $I): void
    {
        $email = 'acceptance-' . bin2hex(random_bytes(6)) . '@example.test';
        CustomerFactory::new()->verified()->create(['email' => $email]);
        $article = ArticleFactory::createOne();
        $selector = '#ware-' . $article->getId()->toRfc4122();
        $badge = '#warenkorb-badge .badge';

        // Guest puts an article into the cart (Turbo Stream updates the badge)
        $I->amOnPage('/');
        $I->click('In den Warenkorb', $selector);
        $I->waitForText('1', 10, $badge);

        // Login takes over the guest cart
        $I->amOnPage('/login');
        $I->fillField('_username', $email);
        $I->fillField('_password', CustomerFactory::PASSWORD);
        $I->click('Anmelden', 'form');
        $I->waitForElement('nav form[action="/logout"]', 10);
        $I->waitForText('1', 10, $badge);

        $I->amOnPage('/warenkorb');
        $I->see($article->getManufacturer()->getName());

        // Start the order and complete it bindingly
        $I->click('Bestellen', 'form.bestellen');
        $I->waitForText('Gesperrt bis', 10);
        $I->click('Verbindlich bestellen');
        $I->waitForText('Bestellung abgeschlossen', 10, 'h1');
        $I->waitForText('0', 10, $badge);
    }
}
