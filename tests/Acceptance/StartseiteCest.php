<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Factory\WareFactory;
use App\Tests\Support\AcceptanceTester;

final class StartseiteCest
{
    public function zeigtAngelegteWareImShop(AcceptanceTester $I): void
    {
        $ware = WareFactory::createOne(['preis' => 123456]);
        $selektor = '#ware-' . $ware->getId()->toRfc4122();

        $I->amOnPage('/');
        $I->see('Shop', 'h1');
        $I->see($ware->getHersteller()->getName(), $selektor);
        $I->see('1.234,56 €', $selektor);
    }

    public function zeigtLeerenShopOhneWaren(AcceptanceTester $I): void
    {
        $I->amOnPage('/');
        $I->see('Keine Waren vorhanden.');
    }
}
