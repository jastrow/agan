<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Entity\Customer;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\Exception\ORMException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Übernimmt nach dem Web-Login (Firewall main) den Session-Warenkorb in den Datenbank-Warenkorb.
 * Globale Listener hängen auch an anderen Firewalls (z. B. api_login, stateless): dort darf die Session
 * nicht angefasst werden.
 */
#[AsEventListener(LoginSuccessEvent::class)]
final readonly class WarenkorbUebernahmeBeimLogin
{
    public const string FIREWALL = 'main';
    public const string FLASH_ABGELEHNT = 'warenkorb_uebernahme_abgelehnt';

    public function __construct(
        private SessionWarenkorb $sessionWarenkorb,
        private UebernahmeInterface $uebernahme,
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

        $positionen = $this->sessionWarenkorb->positionen();
        if ($positionen === []) {
            return;
        }

        try {
            $ergebnis = $this->uebernahme->uebernehmen(customer: $customer, positionen: $positionen);
        } catch (DbalException | ORMException $fehler) {
            $this->logger->error(message: 'Übernahme des Session-Warenkorbs beim Login fehlgeschlagen.', context: [
                'customer' => $customer->getId()->toRfc4122(),
                'exception' => $fehler,
            ]);

            return;
        }

        $this->sessionWarenkorb->leeren();
        $session = $request->getSession();
        if ($ergebnis->hatAblehnungen() && $session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(type: self::FLASH_ABGELEHNT, message: $ergebnis->toArray());
        }
    }
}
