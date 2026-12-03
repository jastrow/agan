<?php

declare(strict_types=1);

namespace App\Order;

use App\Cart\GuestCartMergeListener;
use App\Entity\Customer;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderConflict;
use App\Order\Exception\OrderNotFound;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * After the web login (firewall main), cancels a guest order of the session that is still running and releases
 * the articles.
 * Runs before the cart takeover (higher priority): the items stay in the session cart and are
 * then taken over normally into the database cart.
 */
#[AsEventListener(event: LoginSuccessEvent::class, priority: 10)]
final readonly class GuestOrderCancelListener
{
    public function __construct(
        private GuestOrderSession $session,
        private GuestOrderFlow $orderFlow,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        if (
            $event->getFirewallName() !== GuestCartMergeListener::FIREWALL
            || !$event->getUser() instanceof Customer
            || !$event->getRequest()->hasSession()
        ) {
            return;
        }

        $id = $this->session->id();
        if ($id === null) {
            return;
        }

        try {
            $this->orderFlow->cancel($id);
        } catch (OrderNotFound | OrderAlreadyCompleted) {
            $this->session->forget();
        } catch (OrderConflict $error) {
            $this->logger->error(message: 'Abbruch der Gast-Bestellung beim Login fehlgeschlagen.', context: [
                'order' => $id->toRfc4122(),
                'exception' => $error,
            ]);
        }
    }
}
