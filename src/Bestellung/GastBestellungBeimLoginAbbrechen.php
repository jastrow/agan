<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Bestellung\Exception\BestellungBereitsAbgeschlossen;
use App\Bestellung\Exception\BestellungKonflikt;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Entity\Customer;
use App\Warenkorb\WarenkorbUebernahmeBeimLogin;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Bricht nach dem Web-Login (Firewall main) eine noch laufende Gast-Bestellung der Session ab und gibt die Waren frei.
 * Läuft vor der Warenkorb-Übernahme (höhere Priorität): die Positionen bleiben im Session-Warenkorb und werden
 * danach normal in den Datenbank-Warenkorb übernommen.
 */
#[AsEventListener(event: LoginSuccessEvent::class, priority: 10)]
final readonly class GastBestellungBeimLoginAbbrechen
{
    public function __construct(
        private GastBestellungSitzung $sitzung,
        private SessionBestellung $bestellung,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        if (
            $event->getFirewallName() !== WarenkorbUebernahmeBeimLogin::FIREWALL
            || !$event->getUser() instanceof Customer
            || !$event->getRequest()->hasSession()
        ) {
            return;
        }

        $id = $this->sitzung->id();
        if ($id === null) {
            return;
        }

        try {
            $this->bestellung->abbrechen($id);
        } catch (BestellungNichtGefunden | BestellungBereitsAbgeschlossen) {
            $this->sitzung->vergessen();
        } catch (BestellungKonflikt $fehler) {
            $this->logger->error(message: 'Abbruch der Gast-Bestellung beim Login fehlgeschlagen.', context: [
                'bestellung' => $id->toRfc4122(),
                'exception' => $fehler,
            ]);
        }
    }
}
