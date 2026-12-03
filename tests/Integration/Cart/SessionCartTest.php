<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cart;

use App\Article\ArticleSold;
use App\Cart\AddToCartResult;
use App\Cart\AddToCartRule;
use App\Cart\Exception\ArticleNotFound;
use App\Cart\Exception\CartFull;
use App\Cart\SessionCart;
use App\Cart\View\CartViewBuilder;
use App\Order\GuestOrderSession;
use App\Repository\ArticleRepository;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\OrderFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class SessionCartTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    private RequestStack $stack;

    public function testAddingStoresSnapshotAndTimestampAsScalarInSession(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $article = ArticleFactory::createOne(['price' => 12345]);

        $result = $this->cart()->add($article->getId());

        self::assertSame(AddToCartResult::Added, $result);
        self::assertSame(
            [[
                'articleId' => $article->getId()->toRfc4122(),
                'priceSnapshot' => 12345,
                'addedAt' => '2026-06-15T10:00:00+00:00',
            ]],
            $this->session->get('cart'),
        );
    }

    public function testAddingAgainIsIdempotent(): void
    {
        $article = ArticleFactory::createOne();
        $this->cart()->add($article->getId());

        $result = $this->cart()->add($article->getId());

        self::assertSame(AddToCartResult::AlreadyPresent, $result);
        self::assertCount(1, $this->cart()->items());
    }

    public function testSoldArticleIsRejected(): void
    {
        $article = ArticleFactory::new()->sold()->create();

        $this->expectException(ArticleSold::class);

        $this->cart()->add($article->getId());
    }

    public function testDeletedArticleIsRejected(): void
    {
        $article = ArticleFactory::new()->deleted()->create();

        $this->expectException(ArticleNotFound::class);

        $this->cart()->add($article->getId());
    }

    public function testUnknownArticleIsRejected(): void
    {
        $this->expectException(ArticleNotFound::class);

        $this->cart()->add(Uuid::v7());
    }

    public function testFiftyFirstArticleLeadsToCartFull(): void
    {
        foreach (ArticleFactory::createMany(50) as $article) {
            $this->cart()->add($article->getId());
        }
        $further = ArticleFactory::createOne();

        try {
            $this->cart()->add($further->getId());
            self::fail('WarenkorbVoll erwartet.');
        } catch (CartFull) {
            self::assertCount(50, $this->cart()->items());
        }
    }

    public function testRemoveAndClear(): void
    {
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $this->cart()->add($a->getId());
        $this->cart()->add($b->getId());

        self::assertTrue($this->cart()->remove($a->getId()));
        self::assertFalse($this->cart()->remove($a->getId()));
        self::assertCount(1, $this->cart()->items());

        $this->cart()->clear();
        self::assertSame([], $this->cart()->items());
    }

    public function testShowWithTotalAndFlagsWithoutItemId(): void
    {
        $free = ArticleFactory::createOne(['price' => 1000]);
        $gone = ArticleFactory::createOne(['price' => 2000]);
        $this->cart()->add($free->getId());
        $this->cart()->add($gone->getId());
        $gone->markSold(OrderFactory::new()->completed()->create(), new \DateTimeImmutable('2026-01-02'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $view = $this->cart()->show();

        self::assertSame(2, $view->count);
        self::assertSame(1000, $view->total);
        self::assertNull($view->items[0]->itemId);
        self::assertTrue($view->items[0]->available);
        self::assertFalse($view->items[1]->available);
    }

    public function testPriceChangeShowsDeviationAndSnapshotStays(): void
    {
        $article = ArticleFactory::createOne(['price' => 1000]);
        $this->cart()->add($article->getId());
        $this->connection()->executeStatement(
            'UPDATE article SET price = 1500 WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $view = $this->cart()->show();

        self::assertSame(1000, $view->items[0]->priceSnapshot);
        self::assertSame(1500, $view->items[0]->currentPrice);
        self::assertTrue($view->items[0]->priceChanged);
        self::assertSame(1000, $this->cart()->items()[0]->priceSnapshot);
    }

    public function testCreatesNoRowsInDatabase(): void
    {
        $this->cart()->add(ArticleFactory::createOne()->getId());
        $this->cart()->show();

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM cart'));
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM cart_item'));
    }

    public function testContentSurvivesMigrate(): void
    {
        $article = ArticleFactory::createOne();
        $this->cart()->add($article->getId());

        $this->session->migrate(true);

        self::assertCount(1, $this->cart()->items());
    }

    public function testBrokenEntriesAreIgnored(): void
    {
        $article = ArticleFactory::createOne();
        $this->cart();
        $id = $article->getId()->toRfc4122();
        $this->session->set('cart', [
            'kaputt',
            ['articleId' => 'keine-uuid', 'priceSnapshot' => 1, 'addedAt' => '2026-01-01T00:00:00+00:00'],
            ['articleId' => $id, 'priceSnapshot' => 'x', 'addedAt' => '2026-01-01T00:00:00+00:00'],
            ['articleId' => $id, 'priceSnapshot' => 700, 'addedAt' => 'nie'],
            ['articleId' => $id, 'priceSnapshot' => 700, 'addedAt' => '2026-01-01T00:00:00+00:00'],
        ]);

        $items = $this->cart()->items();

        self::assertCount(1, $items);
        self::assertSame(700, $items[0]->priceSnapshot);
    }

    public function testRemoveArticlesRemovesOnlyTheNamedOnes(): void
    {
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $c = ArticleFactory::createOne();
        foreach ([$a, $b, $c] as $article) {
            $this->cart()->add($article->getId());
        }

        $this->cart()->removeArticles([$a->getId(), $c->getId(), Uuid::v7()]);

        self::assertSame(
            [$b->getId()->toRfc4122()],
            array_map(static fn ($p) => $p->articleId->toRfc4122(), $this->cart()->items()),
        );
    }

    /**
     * The container service uses the global RequestStack; the test needs its own with a mock session,
     * so it is assembled from the real services of the container.
     */
    public function testShowMarksForeignAndOwnReservedArticles(): void
    {
        $other = ArticleFactory::new()->reserved()->create();
        $ownOrder = OrderFactory::new()->inProgress()->create();
        $ownArticle = ArticleFactory::new()->reserved($ownOrder)->create();
        $free = ArticleFactory::createOne();
        $cart = $this->cart();
        foreach ([$other, $ownArticle, $free] as $article) {
            $cart->add($article->getId());
        }
        (new GuestOrderSession($this->stack))->remember($ownOrder->getId());

        $items = $cart->show()->items;

        self::assertTrue($items[0]->reservedByOther);
        self::assertFalse($items[0]->inOwnOrder);
        self::assertFalse($items[1]->reservedByOther);
        self::assertTrue($items[1]->inOwnOrder);
        self::assertFalse($items[2]->reservedByOther);
        self::assertFalse($items[2]->inOwnOrder);
    }

    private function cart(): SessionCart
    {
        if (!isset($this->session)) {
            $this->session = new Session(new MockArraySessionStorage());
            $request = new Request();
            $request->setSession($this->session);
            $this->stack = new RequestStack();
            $this->stack->push($request);
        }
        $c = self::getContainer();

        return new SessionCart(
            $this->stack,
            $c->get(ArticleRepository::class),
            $c->get(AddToCartRule::class),
            $c->get(ClockInterface::class),
            $c->get(CartViewBuilder::class),
            new GuestOrderSession($this->stack),
        );
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
