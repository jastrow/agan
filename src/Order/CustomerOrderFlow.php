<?php

declare(strict_types=1);

namespace App\Order;

use App\Cart\Exception\CartFull;
use App\Entity\Customer;
use App\Entity\Order;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\CartEmpty;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderCanceled;
use App\Order\Exception\OrderConflict;
use App\Order\Exception\OrderExpired;
use App\Order\Exception\OrderNotFound;
use Symfony\Component\Uid\Uuid;

/** Ordering for a logged-in customer: the items come from the cart in the database. */
final readonly class CustomerOrderFlow
{
    public function __construct(
        private OrderStarter $starter,
        private OrderCompleter $completer,
        private OrderCanceler $canceler,
    ) {
    }

    /**
     * @throws CartEmpty
     * @throws CartFull
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function start(Customer $customer): Order
    {
        // The start service reads the items itself after it has locked the cart.
        return $this->starter->startFromCart($customer);
    }

    /**
     * @throws OrderNotFound
     * @throws OrderExpired
     * @throws OrderCanceled
     * @throws OrderAlreadyCompleted
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function complete(Customer $customer, Uuid $id): Order
    {
        return $this->completer->complete(buyer: Buyer::customer($customer), id: $id);
    }

    /**
     * @throws OrderNotFound
     * @throws OrderAlreadyCompleted
     * @throws OrderConflict
     */
    public function cancel(Customer $customer, Uuid $id): void
    {
        $this->canceler->cancel(buyer: Buyer::customer($customer), id: $id);
    }
}
