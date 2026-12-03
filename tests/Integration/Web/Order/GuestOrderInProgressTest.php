<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Order;

use App\Entity\Order;
use App\Order\GuestOrderSession;
use App\Repository\OrderRepository;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use App\Web\ExistingSession;
use App\Web\Order\GuestOrderInProgress;
use App\Web\Order\OrderStage;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class GuestOrderInProgressTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    private RequestStack $stack;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testWithoutSessionNoOrderAndStartsNoSession(): void
    {
        $situation = $this->guestOrderInProgress(startSession: false)->situation();

        self::assertSame(OrderStage::None, $situation->stage);
        self::assertNull($situation->order);
        self::assertFalse($this->session->isStarted());
    }

    public function testSessionWithoutOrderIdIsNone(): void
    {
        self::assertSame(OrderStage::None, $this->guestOrderInProgress()->situation()->stage);
    }

    public function testUnknownOrderIdIsNone(): void
    {
        $guestOrderInProgress = $this->guestOrderInProgress();
        $this->remember(Uuid::v7());

        self::assertSame(OrderStage::None, $guestOrderInProgress->situation()->stage);
    }

    public function testCustomerOrderIsNoneForGuest(): void
    {
        $guestOrderInProgress = $this->guestOrderInProgress();
        $order = OrderFactory::new()->forCustomer(CustomerFactory::createOne())->create();
        $this->remember($order->getId());

        self::assertSame(OrderStage::None, $guestOrderInProgress->situation()->stage);
    }

    public function testInProgressOrderIsInProgress(): void
    {
        $guestOrderInProgress = $this->guestOrderInProgress();
        $order = OrderFactory::createOne();
        $this->remember($order->getId());

        $situation = $guestOrderInProgress->situation();

        self::assertSame(OrderStage::InProgress, $situation->stage);
        self::assertInstanceOf(Order::class, $situation->order);
        self::assertTrue($situation->order->getId()->equals($order->getId()));
        self::assertTrue($guestOrderInProgress->isInProgress());
    }

    public function testExpiredAfterSixtyMinutes(): void
    {
        $guestOrderInProgress = $this->guestOrderInProgress();
        $order = OrderFactory::createOne();
        $this->remember($order->getId());

        self::mockTime('2026-06-15 10:59:59');
        self::assertSame(OrderStage::InProgress, $guestOrderInProgress->situation()->stage);

        self::mockTime('2026-06-15 11:00:00');
        self::assertSame(OrderStage::Expired, $guestOrderInProgress->situation()->stage);
        self::assertFalse($guestOrderInProgress->isInProgress());
    }

    public function testCanceledAndCompleted(): void
    {
        $guestOrderInProgress = $this->guestOrderInProgress();
        $canceled = OrderFactory::new()->canceled()->create();
        $completed = OrderFactory::new()->completed()->create();

        $this->remember($canceled->getId());
        self::assertSame(OrderStage::Canceled, $guestOrderInProgress->situation()->stage);
        self::assertFalse($guestOrderInProgress->isInProgress());

        $this->remember($completed->getId());
        self::assertSame(OrderStage::Completed, $guestOrderInProgress->situation()->stage);
        self::assertFalse($guestOrderInProgress->isInProgress());
    }

    private function remember(Uuid $id): void
    {
        (new GuestOrderSession($this->stack))->remember($id);
    }

    private function guestOrderInProgress(bool $startSession = true): GuestOrderInProgress
    {
        $this->session = new Session(new MockArraySessionStorage());
        if ($startSession) {
            $this->session->start();
        }
        $request = new Request();
        $request->setSession($this->session);
        $this->stack = new RequestStack();
        $this->stack->push($request);
        $c = self::getContainer();

        return new GuestOrderInProgress(
            existingSession: new ExistingSession($this->stack),
            orderSession: new GuestOrderSession($this->stack),
            repository: $c->get(OrderRepository::class),
            clock: $c->get(ClockInterface::class),
        );
    }
}
