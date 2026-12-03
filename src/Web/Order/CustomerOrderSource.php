<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Entity\Customer;
use App\Entity\Order;
use App\Order\CustomerOrderFlow;
use App\Order\OrderThrottle;
use App\Repository\OrderRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/** Running order of the logged-in customer from the database (only their own). */
final readonly class CustomerOrderSource implements OrderSource
{
    public function __construct(
        private CustomerOrderFlow $orderFlow,
        private OrderRepository $repository,
        private ClockInterface $clock,
        private Customer $customer,
    ) {
    }

    public function situation(): OrderSituation
    {
        $id = $this->inProgressId();
        $order = $id === null ? null : $this->repository->findWithItemsAndArticles($id);
        if ($order === null) {
            return new OrderSituation(OrderStage::None);
        }

        return OrderSituation::fromOrder($order, \DateTimeImmutable::createFromInterface($this->clock->now()));
    }

    public function isInProgress(): bool
    {
        return $this->situation()->stage === OrderStage::InProgress;
    }

    public function inProgressId(): ?Uuid
    {
        return $this->repository->findInProgressIdForCustomer($this->customer);
    }

    public function start(): Order
    {
        return $this->orderFlow->start($this->customer);
    }

    public function complete(Uuid $id): Order
    {
        return $this->orderFlow->complete($this->customer, $id);
    }

    public function cancel(Uuid $id): void
    {
        $this->orderFlow->cancel($this->customer, $id);
    }

    public function forget(): void
    {
    }

    public function throttleKey(Request $request): string
    {
        return OrderThrottle::keyForCustomer($this->customer);
    }
}
