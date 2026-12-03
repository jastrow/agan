<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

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
use App\Tests\Factory\ArticleFactory;
use App\Twig\CartFunctions;
use App\Web\Cart\CartActions;
use App\Web\Cart\CartSourceSelector;
use App\Web\Cart\GuestCartSource;
use App\Web\ExistingSession;
use App\Web\Order\GuestOrderInProgress;
use App\Web\Order\GuestOrderSource;
use App\Web\Order\OrderSourceSelector;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class CartFunctionsTest extends KernelTestCase
{
    public function testWithoutSessionNullAndStartsNoSession(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        self::assertSame(0, $this->functions($stack)->cartCount());
        self::assertFalse($session->isStarted());
    }

    public function testWithoutRequestNull(): void
    {
        self::assertSame(0, $this->functions(new RequestStack())->cartCount());
    }

    public function testCountsItems(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->cart($stack)->add(ArticleFactory::createOne()->getId());
        $this->cart($stack)->add(ArticleFactory::createOne()->getId());

        self::assertSame(2, $this->functions($stack)->cartCount());
    }

    private function cart(RequestStack $stack): SessionCart
    {
        $c = self::getContainer();
        return new SessionCart(
            $stack,
            $c->get(ArticleRepository::class),
            $c->get(AddToCartRule::class),
            $c->get(ClockInterface::class),
            $c->get(CartViewBuilder::class),
            new GuestOrderSession($stack),
        );
    }

    private function functions(RequestStack $stack): CartFunctions
    {
        $c = self::getContainer();

        $inProgress = new GuestOrderInProgress(
            new ExistingSession($stack),
            new GuestOrderSession($stack),
            $c->get(OrderRepository::class),
            $c->get(ClockInterface::class),
        );

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $orderSession = new GuestOrderSession($stack);
        $orderSourceSelector = new OrderSourceSelector(
            $security,
            new GuestOrderSource(
                $inProgress,
                $orderSession,
                new GuestOrderFlow(
                    $orderSession,
                    $this->cart($stack),
                    $c->get(OrderStarter::class),
                    $c->get(OrderCompleter::class),
                    $c->get(OrderCanceler::class),
                ),
            ),
            $c->get(CustomerOrderFlow::class),
            $c->get(OrderRepository::class),
            $c->get(ClockInterface::class),
        );

        return new CartFunctions(
            new CartActions(
                new CartSourceSelector(
                    $security,
                    new GuestCartSource($this->cart($stack), new ExistingSession($stack)),
                    self::getContainer()->get(CustomerCart::class),
                ),
                $c->get(ArticleRepository::class),
                $orderSourceSelector,
            ),
            $orderSourceSelector,
        );
    }
}
