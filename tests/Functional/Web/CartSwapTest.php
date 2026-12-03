<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CartSwapTest extends WebTestCase
{
    use GuestCartTrait;

    public function testSwapReplacesItemAtEnd(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $oldArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $otherArticle = ArticleFactory::createOne(['price' => 1000]);
        $newArticle = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 4321]);
        $this->fillGuestCart($client, [$oldArticle, $otherArticle]);

        $this->swapViaFrame($client, $oldArticle, $newArticle);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware wurde getauscht.');
        self::assertSelectorTextContains('#warenkorb-summe', '53,21');
        self::assertSame(
            [$otherArticle->getId()->toRfc4122(), $newArticle->getId()->toRfc4122()],
            $this->guestCartArticleIds($client),
        );
    }

    public function testForeignVersionIsRejected(): void
    {
        $client = static::createClient();
        $oldArticle = ArticleFactory::createOne();
        $newArticle = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$oldArticle]);

        $this->postDirectly($client, $oldArticle, $newArticle);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-danger',
            'Getauscht werden kann nur gegen eine Variante derselben Version.',
        );
        self::assertSame([$oldArticle->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testFullCartLeavesOldItemInPlace(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $oldArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $newArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillGuestCart($client, [$oldArticle, ...ArticleFactory::createMany(49)]);

        $this->postDirectly($client, $oldArticle, $newArticle);

        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Der Warenkorb ist voll. Zum Tauschen zuerst eine Position entfernen.',
        );
        $ids = $this->guestCartArticleIds($client);
        self::assertCount(50, $ids);
        self::assertContains($oldArticle->getId()->toRfc4122(), $ids);
    }

    public function testSoldNewArticleLeavesOldItemInPlace(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $oldArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $newArticle = ArticleFactory::new()->sold()->create(['productVersion' => $productVersion]);
        $this->fillGuestCart($client, [$oldArticle]);

        $this->postDirectly($client, $oldArticle, $newArticle);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware ist nicht mehr verfügbar.');
        self::assertSame([$oldArticle->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testOldNotInCart(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $oldArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $newArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);

        $this->postDirectly($client, $oldArticle, $newArticle);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
        self::assertNotContains($newArticle->getId()->toRfc4122(), $this->guestCartArticleIds($client));
    }

    public function testWithoutCsrfIs403(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $oldArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $newArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillGuestCart($client, [$oldArticle]);

        $client->request('POST', $this->url($oldArticle, $newArticle));

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$oldArticle->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    private function swapViaFrame(KernelBrowser $client, Article $oldArticle, Article $newArticle): void
    {
        $crawler = $client->request('GET', '/warenkorb/alternativen/' . $oldArticle->getId()->toRfc4122());
        $client->submit($crawler->filter('#alternative-' . $newArticle->getId()->toRfc4122() . ' form')->form());
    }

    private function postDirectly(KernelBrowser $client, Article $oldArticle, Article $newArticle): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', $this->url($oldArticle, $newArticle), ['_csrf_token' => $token]);
    }

    private function url(Article $oldArticle, Article $newArticle): string
    {
        return '/warenkorb/tauschen/' . $oldArticle->getId()->toRfc4122() . '/' . $newArticle->getId()->toRfc4122();
    }
}
