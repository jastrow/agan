<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Entity\Order;
use App\Order\GuestOrderFlow;
use App\Order\GuestOrderSession;
use App\Order\OrderThrottle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/** Order of the guest of this session; reading does not start a session. */
final readonly class GuestOrderSource implements OrderSource
{
    public function __construct(
        private GuestOrderInProgress $inProgress,
        private GuestOrderSession $orderSession,
        private GuestOrderFlow $orderFlow,
    ) {
    }

    public function situation(): OrderSituation
    {
        return $this->inProgress->situation();
    }

    public function isInProgress(): bool
    {
        return $this->inProgress->isInProgress();
    }

    public function inProgressId(): ?Uuid
    {
        return $this->orderSession->id();
    }

    public function start(): Order
    {
        return $this->orderFlow->start();
    }

    public function complete(Uuid $id): Order
    {
        return $this->orderFlow->complete($id);
    }

    public function cancel(Uuid $id): void
    {
        $this->orderFlow->cancel($id);
    }

    public function forget(): void
    {
        $this->orderSession->forget();
    }

    public function throttleKey(Request $request): string
    {
        return OrderThrottle::keyForIp($request->getClientIp() ?? 'unbekannt');
    }
}
