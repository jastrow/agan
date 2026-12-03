<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Cart\AddToCartRule;
use App\Cart\SessionCart;
use App\Cart\View\CartViewBuilder;
use App\Entity\Customer;
use App\Order\Buyer;
use App\Order\Exception\CartEmpty;
use App\Order\Exception\OrderNotFound;
use App\Order\GuestOrderFlow;
use App\Order\GuestOrderSession;
use App\Order\OrderStatus;
use App\Repository\ArticleRepository;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class GuestOrderSessionTest extends KernelTestCase
{
    use OrderServicesTrait;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testStartWithoutAccountRemembersOrderIdAndCreatesNoCustomer(): void
    {
        $article = ArticleFactory::createOne(['price' => 1000]);
        $session = $this->newSession();
        $this->cart($session)->add($article->getId());
        $customersBefore = $this->em()->getRepository(Customer::class)->count([]);

        $order = $this->orderFlow($session)->start();

        self::assertNull($order->getCustomer());
        self::assertSame($order->getId()->toRfc4122(), $session->get('order'));
        self::assertSame('in_bestellung', $this->orderRow($order)['status']);
        self::assertSame($order->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
        self::assertSame($customersBefore, $this->em()->getRepository(Customer::class)->count([]));
    }

    public function testCompletionRemovesOrderedItemsAndForgetsOrderId(): void
    {
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $session = $this->newSession();
        $cart = $this->cart($session);
        $cart->add($a->getId());
        $service = $this->orderFlow($session);
        $order = $service->start();
        // After the start another article enters the session cart; it does not belong to the order.
        $cart->add($b->getId());

        $service->complete($order->getId());

        self::assertSame(OrderStatus::Completed, $order->getStatus());
        self::assertTrue($this->articleRow($a)['sold']);
        $ids = array_map(static fn ($p) => $p->articleId->toRfc4122(), $cart->items());
        self::assertSame([$b->getId()->toRfc4122()], $ids);
        self::assertFalse($session->has('order'));
    }

    public function testOtherSessionCannotCompleteOrCancel(): void
    {
        $article = ArticleFactory::createOne();
        $ownSession = $this->newSession();
        $this->cart($ownSession)->add($article->getId());
        $order = $this->orderFlow($ownSession)->start();
        $otherSession = $this->newSession();

        foreach (
            [
            fn () => $this->orderFlow($otherSession)->complete($order->getId()),
            fn () => $this->orderFlow($otherSession)->cancel($order->getId()),
            fn () => $this->orderFlow($this->newSession())->complete($order->getId()),
            ] as $action
        ) {
            try {
                $action();
                self::fail('BestellungNichtGefunden erwartet');
            } catch (OrderNotFound) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame('in_bestellung', $this->orderRow($order)['status']);
    }

    public function testCustomerOrderIsNotReachableViaGuestSession(): void
    {
        $customer = CustomerFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), ArticleFactory::createOne());
        $session = $this->newSession();
        $session->set('order', $order->getId()->toRfc4122());

        $this->expectException(OrderNotFound::class);

        $this->orderFlow($session)->complete($order->getId());
    }

    public function testRestartInSameSessionCancelsOldOrder(): void
    {
        $article = ArticleFactory::createOne();
        $session = $this->newSession();
        $this->cart($session)->add($article->getId());
        $service = $this->orderFlow($session);
        $oldOrder = $service->start();

        $newOrder = $service->start();

        self::assertNotSame($oldOrder->getId()->toRfc4122(), $newOrder->getId()->toRfc4122());
        self::assertSame('abgebrochen', $this->orderRow($oldOrder)['status']);
        self::assertSame($newOrder->getId()->toRfc4122(), $session->get('order'));
        self::assertSame($newOrder->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
    }

    public function testCancelReleasesArticlesAndForgetsOrderId(): void
    {
        $article = ArticleFactory::createOne();
        $session = $this->newSession();
        $cart = $this->cart($session);
        $cart->add($article->getId());
        $service = $this->orderFlow($session);
        $order = $service->start();

        $service->cancel($order->getId());

        self::assertSame('abgebrochen', $this->orderRow($order)['status']);
        self::assertNull($this->articleRow($article)['reserved_by_id']);
        self::assertFalse($session->has('order'));
        self::assertCount(1, $cart->items());
    }

    public function testEmptySessionCartIsRejected(): void
    {
        $session = $this->newSession();

        $this->expectException(CartEmpty::class);

        $this->orderFlow($session)->start();
    }

    public function testBrokenSessionValueYieldsNoOrderId(): void
    {
        $session = $this->newSession();
        $guestOrderSession = $this->guestOrderSession($session);
        self::assertNull($guestOrderSession->id());

        foreach ([42, 'kein-uuid', ['x'], null] as $broken) {
            $session->set('order', $broken);
            self::assertNull($guestOrderSession->id());
        }

        $id = Uuid::v7();
        $guestOrderSession->remember($id);
        self::assertTrue($id->equals($guestOrderSession->id()));
        $guestOrderSession->forget();
        self::assertNull($guestOrderSession->id());
    }

    private function newSession(): Session
    {
        return new Session(new MockArraySessionStorage());
    }

    private function stack(Session $session): RequestStack
    {
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        return $stack;
    }

    private function guestOrderSession(Session $session): GuestOrderSession
    {
        return new GuestOrderSession($this->stack($session));
    }

    private function cart(Session $session): SessionCart
    {
        $c = self::getContainer();

        return new SessionCart(
            $this->stack($session),
            $c->get(ArticleRepository::class),
            $c->get(AddToCartRule::class),
            $c->get(ClockInterface::class),
            $c->get(CartViewBuilder::class),
            $this->guestOrderSession($session),
        );
    }

    private function orderFlow(Session $session): GuestOrderFlow
    {
        return new GuestOrderFlow(
            $this->guestOrderSession($session),
            $this->cart($session),
            $this->starter(),
            $this->completer(),
            $this->canceler(),
        );
    }
}
