<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CartRemoveTest extends WebTestCase
{
    use GuestCartTrait;

    private const string TURBO = 'text/vnd.turbo-stream.html, text/html';

    public function testRemoveWithoutTurboRedirectsWithFlash(): void
    {
        $client = static::createClient();
        $a = ArticleFactory::createOne(['price' => 10000]);
        $b = ArticleFactory::createOne(['price' => 20000]);
        $this->fillGuestCart($client, [$a, $b]);
        $crawler = $client->request('GET', '/cart');

        $client->submit($crawler->filter('#item-' . $a->getId()->toRfc4122() . ' form.remove')->form());

        self::assertResponseRedirects('http://localhost/cart', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-messages .alert-success',
            'Die Ware wurde aus dem Warenkorb entfernt.',
        );
        self::assertSelectorTextSame('#cart-badge .badge', '1');
        self::assertSame([$b->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testRemoveWithTurboStreamReplacesContentBadgeAndFlash(): void
    {
        $client = static::createClient();
        $a = ArticleFactory::createOne(['price' => 10000]);
        $b = ArticleFactory::createOne(['price' => 20000]);
        $this->fillGuestCart($client, [$a, $b]);
        $crawler = $client->request('GET', '/cart');

        $client->submit(
            $crawler->filter('#item-' . $a->getId()->toRfc4122() . ' form.remove')->form(),
            [],
            ['HTTP_ACCEPT' => self::TURBO],
        );

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(
            'text/vnd.turbo-stream.html',
            (string) $client->getResponse()->headers->get('Content-Type'),
        );
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="replace" target="cart-badge">', $content);
        self::assertStringContainsString('<turbo-stream action="replace" target="flash-messages">', $content);
        self::assertStringContainsString('<turbo-stream action="replace" target="cart-content">', $content);
        self::assertStringContainsString('id="cart-total"', $content);
        self::assertStringContainsString('200,00', $content);
        self::assertStringNotContainsString('id="item-' . $a->getId()->toRfc4122() . '"', $content);
        self::assertStringContainsString('id="item-' . $b->getId()->toRfc4122() . '"', $content);
    }

    public function testRemoveWithoutCsrfIs403AndChangesNothing(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);

        $client->request('POST', '/cart/remove/' . $article->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$article->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testRemoveArticleNotInCartReportsNotice(): void
    {
        $client = static::createClient();
        $inCart = ArticleFactory::createOne();
        $otherArticle = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$inCart]);
        $crawler = $client->request('GET', '/cart');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $client->request(
            'POST',
            '/cart/remove/' . $otherArticle->getId()->toRfc4122(),
            ['_csrf_token' => $token],
        );

        self::assertResponseRedirects('http://localhost/cart', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
    }

    public function testClearWithCsrf(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, ArticleFactory::createMany(2));
        $crawler = $client->request('GET', '/cart');

        $client->submit($crawler->filter('form.clear')->form());

        self::assertResponseRedirects('http://localhost/cart', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-success', 'Der Warenkorb wurde geleert.');
        self::assertSelectorTextContains('#cart-content', 'Der Warenkorb ist leer.');
        self::assertSame([], $this->guestCartArticleIds($client));
    }

    public function testClearWithoutCsrfIs403(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);

        $client->request('POST', '/cart/clear');

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->guestCartArticleIds($client));
    }
}
