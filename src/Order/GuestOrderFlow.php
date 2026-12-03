<?php

declare(strict_types=1);

namespace App\Order;

use App\Cart\Exception\CartFull;
use App\Cart\SessionCart;
use App\Entity\Order;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\CartEmpty;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderCanceled;
use App\Order\Exception\OrderConflict;
use App\Order\Exception\OrderExpired;
use App\Order\Exception\OrderNotFound;
use Symfony\Component\Uid\Uuid;

/** Order of a guest without an account: items from the session cart, order ID in the session. */
final readonly class GuestOrderFlow
{
    public function __construct(
        private GuestOrderSession $session,
        private SessionCart $cart,
        private OrderStarter $coreStarter,
        private OrderCompleter $coreCompleter,
        private OrderCanceler $coreCanceler,
    ) {
    }

    /**
     * A guest order of this session that is still running is canceled in the process.
     *
     * @throws CartEmpty
     * @throws CartFull
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function start(): Order
    {
        $inputs = array_map(
            callback: static fn ($item): OrderItemInput => new OrderItemInput(
                articleId: $item->articleId,
                cartPrice: $item->priceSnapshot,
            ),
            array: $this->cart->items(),
        );

        $order = $this->coreStarter->start(buyer: Buyer::guest($this->session->id()), inputs: $inputs);
        $this->session->remember($order->getId());

        return $order;
    }

    /**
     * @throws OrderNotFound
     * @throws OrderExpired
     * @throws OrderCanceled
     * @throws OrderAlreadyCompleted
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function complete(Uuid $id): Order
    {
        $order = $this->coreCompleter->complete(buyer: Buyer::guest($this->session->id()), id: $id);
        $this->cart->removeArticles(array_values(array_map(
            callback: static fn ($item): Uuid => $item->getArticle()->getId(),
            array: $order->getItems()->toArray(),
        )));
        $this->session->forget();

        return $order;
    }

    /**
     * @throws OrderNotFound
     * @throws OrderAlreadyCompleted
     * @throws OrderConflict
     */
    public function cancel(Uuid $id): void
    {
        $this->coreCanceler->cancel(buyer: Buyer::guest($this->session->id()), id: $id);
        $this->session->forget();
    }
}
