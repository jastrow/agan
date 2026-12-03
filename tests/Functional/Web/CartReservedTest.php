<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\GuestCartTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CartReservedTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GuestCartTrait;

    private const string TEXT = 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.';

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    /** @return iterable<string, array{string}> */
    public static function changes(): iterable
    {
        yield 'add' => ['add'];
        yield 'remove' => ['remove'];
        yield 'clear' => ['clear'];
        yield 'swap' => ['swap'];
    }

    #[DataProvider('changes')]
    public function testChangeIsRejectedWithFlashAndRedirectToOverview(string $action): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $inCart = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $newArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillGuestCart($client, [$inCart]);
        $token = $this->startOrder($client);

        $this->action($client, $action, $inCart->getId()->toRfc4122(), $newArticle->getId()->toRfc4122(), $token);

        self::assertResponseRedirects('http://localhost/order', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-warning', self::TEXT);
        self::assertSame([$inCart->getId()->toRfc4122()], $this->guestCartArticleIds($client));
    }

    public function testTurboStreamAddWhenReservedIsRedirect303(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $token = $this->startOrder($client);
        $newArticle = ArticleFactory::createOne();

        $path = '/cart/add/' . $newArticle->getId()->toRfc4122();
        $client->request('POST', $path, ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html',
            'HTTP_REFERER' => 'http://localhost/',
        ]);

        self::assertResponseRedirects('http://localhost/order', 303);
        self::assertCount(1, $this->guestCartArticleIds($client));
    }

    public function testChangeableAgainAfterCancel(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $token = $this->startOrder($client);
        $client->request('POST', '/order/cancel', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);
        $client->followRedirect();
        $newArticle = ArticleFactory::createOne();

        $this->action(
            $client,
            'add',
            $newArticle->getId()->toRfc4122(),
            $newArticle->getId()->toRfc4122(),
            $token,
        );

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertCount(2, $this->guestCartArticleIds($client));
    }

    public function testChangeableAgainAfterExpiry(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $token = $this->startOrder($client);
        $newArticle = ArticleFactory::createOne();

        self::mockTime('2026-06-15 11:00:00');
        $this->action(
            $client,
            'add',
            $newArticle->getId()->toRfc4122(),
            $newArticle->getId()->toRfc4122(),
            $token,
        );

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertCount(2, $this->guestCartArticleIds($client));
    }

    public function testCartShowsNoChangeButtonsWhenReserved(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);

        $client->request('GET', '/cart');

        self::assertSelectorNotExists('form.remove');
        self::assertSelectorNotExists('form.clear');
        self::assertSelectorNotExists('turbo-frame');
        self::assertSelectorExists('#cart-content a[href="/order"]');
    }

    public function testAlternativesShowNoSwapButtonsWhenReserved(): void
    {
        $client = static::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $inCart = ArticleFactory::createOne(['productVersion' => $productVersion]);
        ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillGuestCart($client, [$inCart]);
        $client->request('GET', '/cart/alternatives/' . $inCart->getId()->toRfc4122());
        self::assertSelectorExists('form[action^="/cart/swap/"]');
        $this->startOrder($client);

        $client->request('GET', '/cart/alternatives/' . $inCart->getId()->toRfc4122());

        self::assertSelectorNotExists('form[action^="/cart/swap/"]');
    }

    public function testShopListAndDetailShowDisabledButtonWithNoticeWhenReserved(): void
    {
        $client = static::createClient();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->startOrder($client);

        foreach (['/', '/articles/' . $article->getId()->toRfc4122()] as $path) {
            $client->request('GET', $path);

            self::assertSelectorNotExists('form[action^="/cart/add/"]');
            self::assertSelectorExists('button[disabled][aria-label^="In den Warenkorb"]');
            self::assertSelectorTextContains('main', 'gesperrt');
        }
    }

    public function testShopShowsActiveButtonsWithoutReservation(): void
    {
        $client = static::createClient();
        ArticleFactory::createOne();

        $client->request('GET', '/');

        self::assertSelectorExists('form[action^="/cart/add/"]');
        self::assertSelectorNotExists('button[disabled]');
    }

    /** Starts the order and returns a CSRF token from the overview. */
    private function startOrder(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/cart');
        $client->submit($crawler->filter('form.order')->form());
        self::assertResponseRedirects('http://localhost/order', 303);
        $crawler = $client->request('GET', '/order');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    private function action(
        KernelBrowser $client,
        string $action,
        string $article,
        string $newArticle,
        string $token,
    ): void {
        $path = match ($action) {
            'add' => '/cart/add/' . $newArticle,
            'remove' => '/cart/remove/' . $article,
            'clear' => '/cart/clear',
            default => '/cart/swap/' . $article . '/' . $newArticle,
        };
        $client->request('POST', $path, ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'http://localhost/',
        ]);
    }
}
