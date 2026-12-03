<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Order;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderCanceled;
use App\Order\Exception\OrderConflict;
use App\Order\Exception\OrderExpired;
use App\Order\Exception\OrderNotFound;
use App\Repository\CartRepository;
use App\Repository\OrderRepository;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/** Completes a running order: all articles are sold, all or nothing. */
final readonly class OrderCompleter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderRepository $orderRepository,
        private CartRepository $cartRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws OrderNotFound
     * @throws OrderExpired
     * @throws OrderCanceled
     * @throws OrderAlreadyCompleted
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function complete(Buyer $buyer, Uuid $id): Order
    {
        // Throw the rejection only after the transaction: an exception in the closure closes the EntityManager.
        try {
            $result = $this->entityManager->wrapInTransaction(
                fn (): Order|\DomainException => $this->completeInTransaction(buyer: $buyer, id: $id),
            );
        } catch (OptimisticLockException | DeadlockException $conflict) {
            throw new OrderConflict($conflict);
        }

        if ($result instanceof \DomainException) {
            throw $result;
        }

        return $result;
    }

    private function completeInTransaction(Buyer $buyer, Uuid $id): Order|\DomainException
    {
        $customer = $buyer->getCustomer();
        // Mutex per customer: serializes completion, cancellation and restart of the same buyer.
        $cart = $customer === null ? null : $this->cartRepository->findOrCreateLocked($customer);

        $order = $this->orderRepository->findWithItemsAndArticles($id);
        if ($order === null || !$buyer->mayAccess($order)) {
            return new OrderNotFound();
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $now = $now->setTimestamp($now->getTimestamp());

        $rejection = match ($order->getStatus()) {
            OrderStatus::Canceled => new OrderCanceled(),
            OrderStatus::Completed => new OrderAlreadyCompleted(),
            OrderStatus::InProgress => $order->isExpired($now) ? new OrderExpired() : null,
        };
        if ($rejection !== null) {
            return $rejection;
        }

        $conflicts = [];
        foreach ($order->getItems() as $item) {
            $article = $item->getArticle();
            $reason = match (true) {
                $article->isDeleted() => UnavailabilityReason::Deleted,
                $article->isSold() => UnavailabilityReason::Sold,
                $article->getActiveReservationOrder($now)?->getId()->equals($order->getId()) !== true
                    => UnavailabilityReason::Reserved,
                default => null,
            };
            if ($reason !== null) {
                $conflicts[] = ['articleId' => $article->getId(), 'reason' => $reason];
            }
        }
        if ($conflicts !== []) {
            return new ArticlesNotOrderable($conflicts);
        }

        $order->complete($now);
        $articleIds = [];
        foreach ($order->getItems() as $item) {
            $item->getArticle()->markSold(order: $order, at: $now);
            $articleIds[] = $item->getArticle()->getId();
        }
        $cart?->removeArticles($articleIds);
        $this->entityManager->flush();

        return $order;
    }
}
