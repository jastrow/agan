<?php

declare(strict_types=1);

namespace App\Order;

use App\Cart\Exception\CartFull;
use App\Entity\Customer;
use App\Entity\Order;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\CartEmpty;
use App\Order\Exception\OrderConflict;
use App\Repository\ArticleRepository;
use App\Repository\CartRepository;
use App\Repository\OrderRepository;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/** Starts an order: reserves all articles for 60 minutes for the new order, all or nothing. */
final readonly class OrderStarter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CartRepository $cartRepository,
        private ArticleRepository $articleRepository,
        private OrderRepository $orderRepository,
        private ReservationRule $reservationRule,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Guest path: the inputs are already available (session cart).
     *
     * @param list<OrderItemInput> $inputs
     *
     * @throws CartEmpty
     * @throws CartFull
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function start(Buyer $buyer, array $inputs): Order
    {
        return $this->execute(buyer: $buyer, inputs: $inputs);
    }

    /**
     * Customer path: the items come from the cart in the database and are read only
     * after it is locked.
     *
     * @throws CartEmpty
     * @throws CartFull
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function startFromCart(Customer $customer): Order
    {
        return $this->execute(buyer: Buyer::customer($customer), inputs: null);
    }

    /** @param list<OrderItemInput>|null $inputs null: read from the customer's locked cart */
    private function execute(Buyer $buyer, ?array $inputs): Order
    {
        // Throw the rejection only after the transaction: an exception in the closure closes the EntityManager.
        try {
            $result = $this->entityManager->wrapInTransaction(
                fn (): Order|ArticlesNotOrderable|CartEmpty|CartFull
                    => $this->startInTransaction(buyer: $buyer, inputs: $inputs),
            );
        } catch (OptimisticLockException | DeadlockException $conflict) {
            throw new OrderConflict($conflict);
        }

        if ($result instanceof Order) {
            return $result;
        }

        throw $result;
    }

    /**
     * @param list<OrderItemInput>|null $inputs
     */
    private function startInTransaction(
        Buyer $buyer,
        ?array $inputs,
    ): Order|ArticlesNotOrderable|CartEmpty|CartFull {
        $customer = $buyer->getCustomer();
        if ($customer !== null) {
            // Mutex per customer: serializes parallel starts of the same buyer.
            $cart = $this->cartRepository->findOrCreateLocked($customer);
            if ($inputs === null) {
                $inputs = array_map(
                    callback: static fn (array $row): OrderItemInput => new OrderItemInput(
                        articleId: $row['articleId'],
                        cartPrice: $row['priceSnapshot'],
                    ),
                    array: $this->cartRepository->findItemsWithCurrentData($cart),
                );
            }
        }
        \assert($inputs !== null);

        $byId = [];
        foreach ($inputs as $input) {
            $byId[$input->articleId->toRfc4122()] ??= $input;
        }
        if ($byId === []) {
            return new CartEmpty();
        }
        if (\count($byId) > Order::MAX_ITEMS) {
            return new CartFull();
        }
        ksort($byId);

        $now = $this->now();
        $existing = $this->findExistingInProgress($buyer);
        $articles = $this->articleRepository->findByIds(array_map(
            callback: static fn (OrderItemInput $input): Uuid => $input->articleId,
            array: array_values($byId),
        ));

        $conflicts = [];
        foreach ($byId as $id => $input) {
            $reason = $this->reservationRule->evaluate(
                article: $articles[$id] ?? null,
                now: $now,
                ownExisting: $existing,
            );
            if ($reason !== null) {
                $conflicts[] = ['articleId' => $input->articleId, 'reason' => $reason];
            }
        }
        if ($conflicts !== []) {
            return new ArticlesNotOrderable($conflicts);
        }

        $existing?->cancel($now);

        $order = new Order(customer: $customer, now: $now);
        foreach ($byId as $id => $input) {
            $article = $articles[$id];
            $order->addItem(
                article: $article,
                price: $article->getPrice(),
                cartPrice: $input->cartPrice,
            );
            $article->reserve(order: $order, until: $order->getExpiresAt());
        }
        $this->entityManager->persist($order);
        $this->entityManager->flush();

        return $order;
    }

    private function findExistingInProgress(Buyer $buyer): ?Order
    {
        $customer = $buyer->getCustomer();
        if ($customer !== null) {
            return $this->orderRepository->findInProgressForCustomer($customer);
        }

        $id = $buyer->getOrderIdFromSession();
        $order = $id === null ? null : $this->orderRepository->find($id);

        return $order !== null && $buyer->mayAccess($order)
            && $order->getStatus() === OrderStatus::InProgress
            ? $order
            : null;
    }

    private function now(): \DateTimeImmutable
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());

        return $now->setTimestamp($now->getTimestamp());
    }
}
