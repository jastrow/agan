<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Cart;

use App\Cart\CustomerCart;
use App\Tests\Factory\CustomerFactory;
use App\Web\Cart\CartSourceSelector;
use App\Web\Cart\CustomerCartSource;
use App\Web\Cart\GuestCartSource;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class CartSourceSelectorTest extends KernelTestCase
{
    public function testWithoutLoginGuestSourceIsSelected(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        self::assertInstanceOf(GuestCartSource::class, $this->selector($security)->getCurrent());
    }

    public function testLoggedInAdminGetsGuestSource(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('admin', null));

        self::assertInstanceOf(GuestCartSource::class, $this->selector($security)->getCurrent());
    }

    public function testLoggedInCustomerGetsCustomerSource(): void
    {
        $customer = CustomerFactory::createOne();
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($customer);

        self::assertInstanceOf(CustomerCartSource::class, $this->selector($security)->getCurrent());
    }

    public function testSourceIsWiredInContainer(): void
    {
        $selector = self::getContainer()->get(CartSourceSelector::class);

        self::assertInstanceOf(CartSourceSelector::class, $selector);
        self::assertInstanceOf(GuestCartSource::class, $selector->getCurrent());
    }

    private function selector(Security $security): CartSourceSelector
    {
        return new CartSourceSelector(
            $security,
            self::getContainer()->get(GuestCartSource::class),
            self::getContainer()->get(CustomerCart::class),
        );
    }
}
