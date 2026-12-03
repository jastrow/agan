<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Order\Buyer;
use App\Order\GuestOrderSession;
use App\Repository\OrderRepository;
use App\Web\ExistingSession;
use Symfony\Component\Clock\ClockInterface;

/** Determines the state of the order of the current guest session (does not start a session). */
final readonly class GuestOrderInProgress
{
    public function __construct(
        private ExistingSession $existingSession,
        private GuestOrderSession $orderSession,
        private OrderRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    public function situation(): OrderSituation
    {
        if (!$this->existingSession->exists()) {
            return new OrderSituation(OrderStage::None);
        }

        $id = $this->orderSession->id();
        if ($id === null) {
            return new OrderSituation(OrderStage::None);
        }

        $order = $this->repository->findWithItemsAndArticles($id);
        if ($order === null || !Buyer::guest($id)->mayAccess($order)) {
            return new OrderSituation(OrderStage::None);
        }

        return OrderSituation::fromOrder($order, \DateTimeImmutable::createFromInterface($this->clock->now()));
    }

    public function isInProgress(): bool
    {
        return $this->situation()->stage === OrderStage::InProgress;
    }
}
