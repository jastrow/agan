<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class CartAlternativesTest extends WebTestCase
{
    use GuestCartTrait;

    public function testOnlySameVersionWithoutCurrentAndCartReservedIncluded(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $inCart = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $free = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $reserved = ArticleFactory::new()->reserved()->create(['productVersion' => $productVersion]);
        $otherArticle = ArticleFactory::createOne();
        $id = $current->getId()->toRfc4122();
        $this->fillGuestCart($client, [$current, $inCart]);

        $client->request('GET', '/warenkorb/alternativen/' . $id);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-frame#tauschen-' . $id);
        self::assertSelectorExists('#alternative-' . $free->getId()->toRfc4122());
        self::assertSelectorExists('#alternative-' . $reserved->getId()->toRfc4122());
        self::assertSelectorTextContains('#alternative-' . $reserved->getId()->toRfc4122(), 'reserviert');
        self::assertSelectorNotExists('#alternative-' . $current->getId()->toRfc4122());
        self::assertSelectorNotExists('#alternative-' . $inCart->getId()->toRfc4122());
        self::assertSelectorNotExists('#alternative-' . $otherArticle->getId()->toRfc4122());
        self::assertSelectorTextContains('#alternative-' . $free->getId()->toRfc4122(), $free->getColor()->getName());
    }

    public function testSwapFormTargetsWholePage(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $free = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillGuestCart($client, [$current]);

        $client->request('GET', '/warenkorb/alternativen/' . $current->getId()->toRfc4122());

        $form = '#alternative-' . $free->getId()->toRfc4122() . ' form';
        self::assertSelectorExists($form . '[data-turbo-frame="_top"]');
        self::assertSelectorExists($form . '[action="/warenkorb/tauschen/' . $current->getId()->toRfc4122()
            . '/' . $free->getId()->toRfc4122() . '"]');
        self::assertSelectorExists($form . ' input[name="_csrf_token"]');
    }

    public function testArticleNotInCartIs404(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();

        $client->request('GET', '/warenkorb/alternativen/' . $article->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownArticleIs404(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);

        $client->request('GET', '/warenkorb/alternativen/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testPageLinksToCartPageWithSwapLink(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $id = $article->getId()->toRfc4122();
        $this->fillGuestCart($client, [$article]);

        $client->request('GET', '/warenkorb');

        self::assertSelectorExists('#position-' . $id . ' turbo-frame#tauschen-' . $id
            . ' a[href="/warenkorb/alternativen/' . $id . '"]');
    }

    public function testFrameHasCancelLinkHeadingAndSwapContext(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $free = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $id = $current->getId()->toRfc4122();
        $this->fillGuestCart($client, [$current]);

        $client->request('GET', '/warenkorb/alternativen/' . $id);

        self::assertSelectorExists('turbo-frame a[href="/warenkorb"][data-turbo-frame="_top"]');
        self::assertSelectorTextContains('turbo-frame h2', $current->getProductVersion()->getName());
        self::assertSelectorExists(sprintf(
            '#alternative-%s form button[aria-label="Tauschen: %s %s %s %s"]',
            $free->getId()->toRfc4122(),
            $free->getManufacturer()->getName(),
            $free->getProductModel()->getName(),
            $free->getProductVersion()->getName(),
            $free->getColor()->getName(),
        ));
    }

    public function testMoreThanOnePageHasPaginationInFrame(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 999000]);
        foreach (range(1, 21) as $i) {
            ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => $i * 1000]);
        }
        $id = $current->getId()->toRfc4122();
        $this->fillGuestCart($client, [$current]);

        $crawler = $client->request('GET', '/warenkorb/alternativen/' . $id);

        self::assertSelectorCount(20, '[id^="alternative-"]');
        $link = $crawler->filter('turbo-frame .pagination a.page-link')->reduce(
            static fn ($n): bool => $n->text() === '2',
        )->first();
        self::assertSame('/warenkorb/alternativen/' . $id . '?page=2', $link->attr('href'));

        $client->click($link->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-frame#tauschen-' . $id);
        self::assertSelectorCount(1, '[id^="alternative-"]');
    }
}
