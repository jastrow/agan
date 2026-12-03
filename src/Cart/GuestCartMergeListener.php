<?php

declare(strict_types=1);

namespace App\Cart;

use App\Entity\Customer;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\Exception\ORMException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Takes over the session cart into the database cart after the web login (firewall main).
 * Global listeners also hook into other firewalls (e.g. api_login, stateless): the session
 * must not be touched there.
 */
#[AsEventListener(LoginSuccessEvent::class)]
final readonly class GuestCartMergeListener
{
    public const string FIREWALL = 'main';
    public const string FLASH_REJECTED = 'cart_merge_rejected';

    public function __construct(
        private SessionCart $sessionCart,
        private CartMergerInterface $merger,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $customer = $event->getUser();
        $request = $event->getRequest();
        if ($event->getFirewallName() !== self::FIREWALL || !$customer instanceof Customer || !$request->hasSession()) {
            return;
        }

        $items = $this->sessionCart->items();
        if ($items === []) {
            return;
        }

        try {
            $result = $this->merger->merge(customer: $customer, items: $items);
        } catch (DbalException | ORMException $error) {
            $this->logger->error(message: 'Übernahme des Session-Warenkorbs beim Login fehlgeschlagen.', context: [
                'customer' => $customer->getId()->toRfc4122(),
                'exception' => $error,
            ]);

            return;
        }

        $this->sessionCart->clear();
        $session = $request->getSession();
        if ($result->hasRejections() && $session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(type: self::FLASH_REJECTED, message: $result->toArray());
        }
    }
}
