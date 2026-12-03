<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\AcceptanceTester;

final class HomeCest
{
    public function showsCreatedArticleInShop(AcceptanceTester $I): void
    {
        $article = ArticleFactory::createOne(['price' => 123456]);
        $selector = '#article-' . $article->getId()->toRfc4122();

        $I->amOnPage('/');
        $I->see('Shop', 'h1');
        $I->see($article->getManufacturer()->getName(), $selector);
        $I->see('1.234,56 €', $selector);
    }

    public function showsEmptyShopWithoutArticles(AcceptanceTester $I): void
    {
        $I->amOnPage('/');
        $I->see('Keine Waren vorhanden.');
    }
}
