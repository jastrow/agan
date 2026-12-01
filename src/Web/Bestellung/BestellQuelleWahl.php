<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use App\Bestellung\CustomerBestellung;
use App\Entity\Customer;
use App\Repository\BestellungRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;

/**
 * Wählt je nach Anmeldung die Bestell-Quelle der Weboberfläche.
 */
final readonly class BestellQuelleWahl
{
    public function __construct(
        private Security $security,
        private GastBestellQuelle $gast,
        private CustomerBestellung $customerBestellung,
        private BestellungRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    public function aktuelle(): BestellQuelle
    {
        $user = $this->security->getUser();
        if ($user instanceof Customer) {
            return new CustomerBestellQuelle($this->customerBestellung, $this->repository, $this->clock, $user);
        }

        return $this->gast;
    }
}
