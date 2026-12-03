<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Order;

use App\Entity\Customer;
use App\Order\CustomerOrderFlow;
use App\Order\OrderThrottle;
use App\Repository\OrderRepository;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use App\Web\Order\CustomerOrderSource;
use App\Web\Order\OrderStage;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;

final class CustomerOrderSourceTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testStateWithoutInProgressOrderIsNone(): void
    {
        $customer = CustomerFactory::createOne();
        OrderFactory::new()->forCustomer($customer)->canceled()->create();

        $source = $this->source($customer);

        self::assertSame(OrderStage::None, $source->situation()->stage);
        self::assertNull($source->inProgressId());
        self::assertFalse($source->isInProgress());
    }

    public function testStateWithInProgressOrderIsInProgress(): void
    {
        $customer = CustomerFactory::createOne();
        $order = OrderFactory::new()->forCustomer($customer)->create();

        $source = $this->source($customer);
        $situation = $source->situation();

        self::assertSame(OrderStage::InProgress, $situation->stage);
        self::assertNotNull($situation->order);
        self::assertTrue($situation->order->getId()->equals($order->getId()));
        self::assertTrue($source->isInProgress());
        self::assertNotNull($source->inProgressId());
        self::assertTrue($source->inProgressId()->equals($order->getId()));
    }

    public function testStateAfterExpiryIsExpired(): void
    {
        $customer = CustomerFactory::createOne();
        OrderFactory::new()->forCustomer($customer)->create();
        $source = $this->source($customer);

        self::mockTime('2026-06-15 11:00:00');

        self::assertSame(OrderStage::Expired, $source->situation()->stage);
        self::assertFalse($source->isInProgress());
    }

    public function testForeignInProgressOrderIsNone(): void
    {
        OrderFactory::new()->forCustomer(CustomerFactory::createOne())->create();

        self::assertSame(OrderStage::None, $this->source(CustomerFactory::createOne())->situation()->stage);
    }

    public function testThrottleKeyIsCustomerKey(): void
    {
        $customer = CustomerFactory::createOne();
        $request = Request::create('/bestellung/starten', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']);

        self::assertSame(
            OrderThrottle::keyForCustomer($customer),
            $this->source($customer)->throttleKey($request),
        );
    }

    private function source(Customer $customer): CustomerOrderSource
    {
        $c = self::getContainer();

        return new CustomerOrderSource(
            $c->get(CustomerOrderFlow::class),
            $c->get(OrderRepository::class),
            $c->get(ClockInterface::class),
            $customer,
        );
    }
}
