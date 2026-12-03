<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Uid\Uuid;

final class CartAddTest extends WebTestCase
{
    use GuestCartTrait;

    private const string TURBO = 'text/vnd.turbo-stream.html, text/html';

    public function testAddWithoutTurboRedirectsWithFlashAndBadge(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();

        $this->addViaList($client, $article);

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertSelectorTextSame('#cart-badge .badge', '1');
        self::assertSame([$article->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testTurboStreamTargetsExistAsIdsOnShopPage(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();

        $this->addViaList($client, $article, self::TURBO);

        $content = (string) $client->getResponse()->getContent();
        preg_match_all('/<turbo-stream [^>]*target="([^"]+)"/', $content, $matches);
        self::assertGreaterThanOrEqual(2, count($matches[1]));

        $client->request('GET', '/');
        foreach ($matches[1] as $target) {
            self::assertSelectorExists('#' . $target);
        }
    }

    public function testAddWithTurboStreamReplacesBadgeAndFlash(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();

        $this->addViaList($client, $article, self::TURBO);

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(
            'text/vnd.turbo-stream.html',
            (string) $client->getResponse()->headers->get('Content-Type'),
        );
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="replace" target="cart-badge">', $content);
        self::assertStringContainsString('<turbo-stream action="replace" target="flash-messages">', $content);
        self::assertStringContainsString('id="cart-badge"', $content);
        self::assertStringContainsString('Die Ware liegt jetzt im Warenkorb.', $content);
        self::assertStringNotContainsString('cart-content', $content);

        // Message was not additionally remembered as flash
        $client->request('GET', '/');
        self::assertSelectorNotExists('#flash-messages .alert');
        self::assertSelectorTextSame('#cart-badge .badge', '1');
    }

    public function testDuplicateAddReportsAlreadyPresent(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);

        $this->addViaList($client, $article);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-info', 'Die Ware liegt bereits im Warenkorb.');
        self::assertSelectorTextSame('#cart-badge .badge', '1');
        self::assertCount(1, $this->guestCartArticleIds($client));
    }

    public function testSoldArticleReportsUnavailable(): void
    {
        $client = static::createClient();
        $token = $this->tokenFromList($client);
        $article = ArticleFactory::new()->sold()->create();

        $client->request('POST', $this->url($article), ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-warning', 'Die Ware ist nicht mehr verfügbar.');
        self::assertSelectorTextSame('#cart-badge .badge', '0');
    }

    public function testUnknownArticleReportsUnavailable(): void
    {
        $client = static::createClient();
        $token = $this->tokenFromList($client);

        $url = '/cart/add/' . Uuid::v7()->toRfc4122();
        $client->request('POST', $url, ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-warning', 'Die Ware ist nicht mehr verfügbar.');
    }

    public function testFullCartReportsFullWithoutChanging(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, ArticleFactory::createMany(50));
        $newArticle = ArticleFactory::createOne();

        $this->addViaList($client, $newArticle);

        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-messages .alert-warning',
            'Der Warenkorb ist voll (maximal 50 Positionen).',
        );
        self::assertSelectorTextSame('#cart-badge .badge', '50');
        self::assertCount(50, $this->guestCartArticleIds($client));
    }

    public function testWithoutCsrfTokenIs403AndArticleNotInCart(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $existing = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$existing]);
        $client->request('GET', '/');

        $client->request('POST', $this->url($article));

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$existing->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testInvalidTokenIs403(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $existing = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$existing]);
        $client->request('GET', '/');

        $client->request('POST', $this->url($article), ['_csrf_token' => 'falsch']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$existing->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testForeignOriginIs403(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $existing = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$existing]);
        $token = $this->tokenFromList($client);

        $client->request('POST', $this->url($article), ['_csrf_token' => $token], server: [
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_REFERER' => 'https://evil.example/',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$existing->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testForeignRefererLeadsBackToShop(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $token = $this->tokenFromList($client);

        $client->request('POST', $this->url($article), ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'https://evil.example/seite',
        ]);

        self::assertResponseRedirects('http://localhost/', 303);
    }

    public function testSameRefererLeadsBackToDetailPage(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $url = '/articles/' . $article->getId()->toRfc4122();
        $crawler = $client->request('GET', $url);

        $client->submit($crawler->filter('#article-detail form')->form());

        self::assertResponseRedirects('http://localhost' . $url, 303);
    }

    public function testGetOnAddIsNotAllowed(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();

        $client->request('GET', $this->url($article));

        self::assertResponseStatusCodeSame(405);
    }

    private function addViaList(KernelBrowser $client, Article $article, ?string $accept = null): void
    {
        $crawler = $client->request('GET', '/');
        $server = $accept === null ? [] : ['HTTP_ACCEPT' => $accept];
        $client->submit($this->articleForm($crawler, $article), [], $server);
    }

    private function articleForm(Crawler $crawler, Article $article): Form
    {
        return $crawler->filter(sprintf('#article-%s form', $article->getId()->toRfc4122()))->form();
    }

    private function tokenFromList(KernelBrowser $client): string
    {
        ArticleFactory::createOne();
        $crawler = $client->request('GET', '/');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    private function url(Article $article): string
    {
        return '/cart/add/' . $article->getId()->toRfc4122();
    }
}
