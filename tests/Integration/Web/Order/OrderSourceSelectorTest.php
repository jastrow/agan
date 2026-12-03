<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Order;

use App\Order\CustomerOrderFlow;
use App\Repository\OrderRepository;
use App\Tests\Factory\CustomerFactory;
use App\Web\Order\CustomerOrderSource;
use App\Web\Order\GuestOrderSource;
use App\Web\Order\OrderSourceSelector;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class OrderSourceSelectorTest extends KernelTestCase
{
    public function testWithoutLoginGuestSource(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        self::assertInstanceOf(GuestOrderSource::class, $this->selector($security)->getCurrent());
    }

    public function testLoggedInAdminGetsGuestSource(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('admin', null));

        self::assertInstanceOf(GuestOrderSource::class, $this->selector($security)->getCurrent());
    }

    public function testWithCustomerCustomerSource(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(CustomerFactory::createOne());

        self::assertInstanceOf(CustomerOrderSource::class, $this->selector($security)->getCurrent());
    }

    public function testSourceIsWiredInContainer(): void
    {
        $selector = self::getContainer()->get(OrderSourceSelector::class);

        self::assertInstanceOf(OrderSourceSelector::class, $selector);
        self::assertInstanceOf(GuestOrderSource::class, $selector->getCurrent());
    }

    private function selector(Security $security): OrderSourceSelector
    {
        $c = self::getContainer();

        return new OrderSourceSelector(
            $security,
            $c->get(GuestOrderSource::class),
            $c->get(CustomerOrderFlow::class),
            $c->get(OrderRepository::class),
            $c->get(ClockInterface::class),
        );
    }
}
