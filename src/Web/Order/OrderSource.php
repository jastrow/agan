<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Cart\Exception\CartFull;
use App\Entity\Order;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\CartEmpty;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderCanceled;
use App\Order\Exception\OrderConflict;
use App\Order\Exception\OrderExpired;
use App\Order\Exception\OrderNotFound;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/** Order of the current buyer in the web UI: guest (session) or logged-in customer (database). */
interface OrderSource
{
    public function situation(): OrderSituation;

    public function isInProgress(): bool;

    /** ID of the own order if there is one; never from the request. */
    public function inProgressId(): ?Uuid;

    /**
     * @throws CartEmpty
     * @throws CartFull
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function start(): Order;

    /**
     * @throws OrderNotFound
     * @throws OrderExpired
     * @throws OrderCanceled
     * @throws OrderAlreadyCompleted
     * @throws ArticlesNotOrderable
     * @throws OrderConflict
     */
    public function complete(Uuid $id): Order;

    /**
     * @throws OrderNotFound
     * @throws OrderAlreadyCompleted
     * @throws OrderConflict
     */
    public function cancel(Uuid $id): void;

    /** Forgets a remembered order ID (guest only; no effect for a customer). */
    public function forget(): void;

    public function throttleKey(Request $request): string;
}
