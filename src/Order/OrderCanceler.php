<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Customer;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderConflict;
use App\Order\Exception\OrderNotFound;
use App\Repository\CartRepository;
use App\Repository\OrderRepository;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/** Cancels a running order and releases its reservations (also after the 60 minutes have passed). */
final readonly class OrderCanceler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderRepository $orderRepository,
        private CartRepository $cartRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Idempotent: an already canceled order stays canceled.
     *
     * @throws OrderNotFound
     * @throws OrderAlreadyCompleted
     * @throws OrderConflict
     */
    public function cancel(Buyer $buyer, Uuid $id): void
    {
        // Throw the rejection only after the transaction: an exception in the closure closes the EntityManager.
        try {
            $rejection = $this->entityManager->wrapInTransaction(
                fn (): ?\DomainException => $this->cancelInTransaction(buyer: $buyer, id: $id),
            );
        } catch (OptimisticLockException | DeadlockException $conflict) {
            throw new OrderConflict($conflict);
        }

        if ($rejection !== null) {
            throw $rejection;
        }
    }

    /** For account deletion: runs in the caller's transaction and does not lock the cart itself. */
    public function cancelInProgressForCustomer(Customer $customer): void
    {
        $this->orderRepository->findInProgressForCustomer($customer)?->cancel($this->now());
    }

    private function cancelInTransaction(Buyer $buyer, Uuid $id): ?\DomainException
    {
        $customer = $buyer->getCustomer();
        if ($customer !== null) {
            // Mutex per customer: serializes completion, cancellation and restart of the same buyer.
            $this->cartRepository->findOrCreateLocked($customer);
        }

        $order = $this->orderRepository->findWithItemsAndArticles($id);
        if ($order === null || !$buyer->mayAccess($order)) {
            return new OrderNotFound();
        }

        switch ($order->getStatus()) {
            case OrderStatus::Completed:
                return new OrderAlreadyCompleted();
            case OrderStatus::Canceled:
                return null;
            case OrderStatus::InProgress:
                $order->cancel($this->now());
                $this->entityManager->flush();

                return null;
        }
    }

    private function now(): \DateTimeImmutable
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());

        return $now->setTimestamp($now->getTimestamp());
    }
}
