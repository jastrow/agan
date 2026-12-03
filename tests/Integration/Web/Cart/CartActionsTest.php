<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Cart;

use App\Cart\AddToCartRule;
use App\Cart\CustomerCart;
use App\Cart\SessionCart;
use App\Cart\View\CartViewBuilder;
use App\Order\CustomerOrderFlow;
use App\Order\GuestOrderFlow;
use App\Order\GuestOrderSession;
use App\Order\OrderCanceler;
use App\Order\OrderCompleter;
use App\Order\OrderStarter;
use App\Repository\ArticleRepository;
use App\Repository\OrderRepository;
use App\Repository\ResultPage;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\OrderFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Web\Cart\CartActions;
use App\Web\Cart\CartMessage;
use App\Web\Cart\CartSourceSelector;
use App\Web\Cart\GuestCartSource;
use App\Web\ExistingSession;
use App\Web\Order\GuestOrderInProgress;
use App\Web\Order\GuestOrderSource;
use App\Web\Order\OrderSourceSelector;
use App\Web\PageSelection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class CartActionsTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    private RequestStack $stack;

    public function testNewArticleIsAdded(): void
    {
        $article = ArticleFactory::createOne();

        $message = $this->actions()->add($article->getId());

        self::assertSame(CartMessage::Added, $message);
        self::assertSame(1, $this->actions()->count());
    }

    public function testDuplicateYieldsAlreadyPresentWithoutSecondItem(): void
    {
        $article = ArticleFactory::createOne();
        $this->actions()->add($article->getId());

        $message = $this->actions()->add($article->getId());

        self::assertSame(CartMessage::AlreadyPresent, $message);
        self::assertSame(1, $this->actions()->count());
    }

    public function testSoldArticleIsNotAvailable(): void
    {
        $article = ArticleFactory::new()->sold()->create();

        self::assertSame(CartMessage::Unavailable, $this->actions()->add($article->getId()));
        self::assertSame(0, $this->actions()->count());
    }

    public function testDeletedArticleIsNotAvailable(): void
    {
        $article = ArticleFactory::new()->deleted()->create();

        self::assertSame(CartMessage::Unavailable, $this->actions()->add($article->getId()));
    }

    public function testUnknownArticleIsNotAvailable(): void
    {
        self::assertSame(CartMessage::Unavailable, $this->actions()->add(Uuid::v7()));
    }

    public function testFullCartReportsFull(): void
    {
        foreach (ArticleFactory::createMany(50) as $article) {
            $this->actions()->add($article->getId());
        }

        $message = $this->actions()->add(ArticleFactory::createOne()->getId());

        self::assertSame(CartMessage::Full, $message);
        self::assertSame(50, $this->actions()->count());
    }

    public function testCountWithoutSessionIsZeroAndStartsNoSession(): void
    {
        $actions = $this->actions(startSession: false);

        self::assertSame(0, $actions->count());
        self::assertFalse($this->session->isStarted());
    }

    public function testShowWithoutSessionIsEmptyWithoutSessionStart(): void
    {
        $view = $this->actions(startSession: false)->show();

        self::assertSame([], $view->items);
        self::assertSame(0, $view->total);
        self::assertFalse($this->session->isStarted());
    }

    public function testRemovingUnknownArticleReportsNotInCart(): void
    {
        self::assertSame(CartMessage::NotInCart, $this->actions()->remove(Uuid::v7()));
    }

    public function testRemoveAndClear(): void
    {
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $actions = $this->actions();
        $actions->add($a->getId());
        $actions->add($b->getId());

        self::assertSame(CartMessage::Removed, $actions->remove($a->getId()));
        self::assertSame(1, $actions->count());
        self::assertSame(CartMessage::Cleared, $actions->clear());
        self::assertSame(0, $actions->count());
    }

    public function testAlternativesOnlySameVersionAscendingPriceWithoutCurrentAndCart(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $currentArticle = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 5000]);
        $inCart = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 6000]);
        $expensive = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 9000]);
        $inexpensive = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 1000]);
        $reservedByOther = ArticleFactory::new()->reserved()
            ->create(['productVersion' => $productVersion, 'price' => 4000]);
        ArticleFactory::createOne(['price' => 10]);
        ArticleFactory::new()->sold()->create(['productVersion' => $productVersion, 'price' => 20]);
        $actions = $this->actions();
        $actions->add($currentArticle->getId());
        $actions->add($inCart->getId());

        $page = $actions->alternatives($currentArticle->getId(), new PageSelection(1));

        self::assertInstanceOf(ResultPage::class, $page);
        self::assertSame(
            [
                $inexpensive->getId()->toRfc4122(),
                $reservedByOther->getId()->toRfc4122(),
                $expensive->getId()->toRfc4122(),
            ],
            array_map(static fn ($w): string => $w->getId()->toRfc4122(), $page->items),
        );
        self::assertSame(5, $page->total);
    }

    public function testAlternativesArticleNotInCartOrWithoutSessionIsNull(): void
    {
        $article = ArticleFactory::createOne();

        self::assertNull($this->actions()->alternatives($article->getId(), new PageSelection(1)));
        self::assertNull($this->actions()->alternatives(Uuid::v7(), new PageSelection(1)));
    }

    public function testAlternativesWithoutSessionIsNull(): void
    {
        $article = ArticleFactory::createOne();

        self::assertNull($this->actions(startSession: false)->alternatives($article->getId(), new PageSelection(1)));
    }

    public function testSwapReplacesItemAtEnd(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $otherArticle = ArticleFactory::createOne();
        $replacement = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $actions = $this->actions();
        $actions->add($current->getId());
        $actions->add($otherArticle->getId());

        self::assertSame(CartMessage::Swapped, $actions->swap($current->getId(), $replacement->getId()));

        self::assertSame(
            [$otherArticle->getId()->toRfc4122(), $replacement->getId()->toRfc4122()],
            $this->cartArticleIds($actions),
        );
    }

    public function testSwapWritesPriceSnapshotOfNewArticle(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 1000]);
        $replacement = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 4321]);
        $actions = $this->actions();
        $actions->add($current->getId());

        $actions->swap($current->getId(), $replacement->getId());

        $items = $actions->show()->items;
        self::assertCount(1, $items);
        self::assertTrue($items[0]->articleId->equals($replacement->getId()));
        self::assertSame(4321, $items[0]->priceSnapshot);
    }

    public function testSwapOtherVersionStaysUnchanged(): void
    {
        $current = ArticleFactory::createOne();
        $replacement = ArticleFactory::createOne();
        $actions = $this->actions();
        $actions->add($current->getId());

        self::assertSame(CartMessage::DifferentVersion, $actions->swap($current->getId(), $replacement->getId()));
        self::assertSame([$current->getId()->toRfc4122()], $this->cartArticleIds($actions));
    }

    public function testSwapInFullCartReportsSwapFull(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $replacement = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $actions = $this->actions();
        $actions->add($current->getId());
        foreach (ArticleFactory::createMany(49) as $article) {
            $actions->add($article->getId());
        }

        self::assertSame(CartMessage::SwapLimitReached, $actions->swap($current->getId(), $replacement->getId()));
        self::assertSame(50, $actions->count());
        self::assertContains($current->getId()->toRfc4122(), $this->cartArticleIds($actions));
    }

    public function testSwapForSoldArticleStaysUnchanged(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $replacement = ArticleFactory::new()->sold()->create(['productVersion' => $productVersion]);
        $actions = $this->actions();
        $actions->add($current->getId());

        self::assertSame(CartMessage::Unavailable, $actions->swap($current->getId(), $replacement->getId()));
        self::assertSame([$current->getId()->toRfc4122()], $this->cartArticleIds($actions));
    }

    public function testSwapForUnknownArticleIsNotAvailable(): void
    {
        $current = ArticleFactory::createOne();
        $actions = $this->actions();
        $actions->add($current->getId());

        self::assertSame(CartMessage::Unavailable, $actions->swap($current->getId(), Uuid::v7()));
        self::assertSame(1, $actions->count());
    }

    public function testSwapOldNotInCart(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $replacement = ArticleFactory::createOne(['productVersion' => $productVersion]);

        self::assertSame(CartMessage::NotInCart, $this->actions()->swap($current->getId(), $replacement->getId()));
        self::assertSame(0, $this->actions()->count());
    }

    public function testSwapForAlreadyContainedArticleStaysUnchanged(): void
    {
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $replacement = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $actions = $this->actions();
        $actions->add($current->getId());
        $actions->add($replacement->getId());

        self::assertSame(CartMessage::AlreadyPresent, $actions->swap($current->getId(), $replacement->getId()));
        self::assertSame(CartMessage::AlreadyPresent, $actions->swap($current->getId(), $current->getId()));
        self::assertSame(2, $actions->count());
    }

    public function testInProgressOrderBlocksAllFourChangesAndLeavesItemsUnchanged(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $productVersion = ProductVersionFactory::createOne();
        $current = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $replacement = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $further = ArticleFactory::createOne();
        $actions = $this->actions();
        $actions->add($current->getId());
        $this->orderInProgress();

        self::assertSame(CartMessage::Reserved, $actions->add($further->getId()));
        self::assertSame(CartMessage::Reserved, $actions->remove($current->getId()));
        self::assertSame(CartMessage::Reserved, $actions->swap($current->getId(), $replacement->getId()));
        self::assertSame(CartMessage::Reserved, $actions->clear());

        self::assertSame([$current->getId()->toRfc4122()], $this->cartArticleIds($actions));
    }

    public function testCartIsChangeableAgainAfterOrderExpiry(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $article = ArticleFactory::createOne();
        $actions = $this->actions();
        $this->orderInProgress();
        self::assertSame(CartMessage::Reserved, $actions->add($article->getId()));

        self::mockTime('2026-06-15 11:00:00');

        self::assertSame(CartMessage::Added, $actions->add($article->getId()));
        self::assertSame(CartMessage::Cleared, $actions->clear());
    }

    public function testReservedHasWarningTypeAndText(): void
    {
        self::assertSame('warning', CartMessage::Reserved->type());
        self::assertSame(
            'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.',
            CartMessage::Reserved->text(),
        );
    }

    private function orderInProgress(): void
    {
        $this->actions();
        $order = OrderFactory::createOne();
        (new GuestOrderSession($this->stack))->remember($order->getId());
    }

    /**
     * @return list<string>
     */
    private function cartArticleIds(CartActions $actions): array
    {
        return array_map(
            static fn ($p): string => $p->articleId->toRfc4122(),
            $actions->show()->items,
        );
    }

    private function actions(bool $startSession = true): CartActions
    {
        if (!isset($this->session)) {
            $this->session = new Session(new MockArraySessionStorage());
            if ($startSession) {
                $this->session->start();
            }
            $request = new Request();
            $request->setSession($this->session);
            $this->stack = new RequestStack();
            $this->stack->push($request);
        }
        $c = self::getContainer();
        $repository = $c->get(ArticleRepository::class);
        $cart = new SessionCart(
            $this->stack,
            $repository,
            $c->get(AddToCartRule::class),
            $c->get(ClockInterface::class),
            $c->get(CartViewBuilder::class),
            new GuestOrderSession($this->stack),
        );

        $inProgress = new GuestOrderInProgress(
            new ExistingSession($this->stack),
            new GuestOrderSession($this->stack),
            $c->get(OrderRepository::class),
            $c->get(ClockInterface::class),
        );

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $orderSession = new GuestOrderSession($this->stack);
        $orderSourceSelector = new OrderSourceSelector(
            $security,
            new GuestOrderSource(
                $inProgress,
                $orderSession,
                new GuestOrderFlow(
                    $orderSession,
                    $cart,
                    $c->get(OrderStarter::class),
                    $c->get(OrderCompleter::class),
                    $c->get(OrderCanceler::class),
                ),
            ),
            $c->get(CustomerOrderFlow::class),
            $c->get(OrderRepository::class),
            $c->get(ClockInterface::class),
        );

        return new CartActions(
            new CartSourceSelector(
                $security,
                new GuestCartSource($cart, new ExistingSession($this->stack)),
                $c->get(CustomerCart::class),
            ),
            $repository,
            $orderSourceSelector,
        );
    }
}
