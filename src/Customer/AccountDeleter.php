<?php

declare(strict_types=1);

namespace App\Customer;

use App\Bestellung\BestellungAbbrechen;
use App\Entity\Customer;
use App\Repository\ResetPasswordRequestRepository;
use App\Repository\WarenkorbRepository;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RevokeRefreshTokenManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Soft Delete: Datensatz mit ID und E-Mail bleibt (Reaktivierung per Registrierung),
 * laufende Bestellung wird abgebrochen (Sperren frei), alle Refresh-Tokens und offenen Reset-Links
 * werden in derselben Transaktion entwertet.
 */
final readonly class AccountDeleter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private RevokeRefreshTokenManagerInterface $refreshTokenRevoker,
        private ResetPasswordRequestRepository $resetPasswordRequestRepository,
        private WarenkorbRepository $warenkorbRepository,
        private BestellungAbbrechen $bestellungAbbrechen,
    ) {
    }

    public function delete(Customer $customer): void
    {
        $this->entityManager->wrapInTransaction(function () use ($customer): void {
            $customer->markDeleted($this->clock->now());
            $this->refreshTokenRevoker->revokeAllForUser($customer);
            $this->resetPasswordRequestRepository->removeAllForCustomer($customer);
            $this->warenkorbRepository->leereFuerCustomer($customer);
            $this->bestellungAbbrechen->laufendeFuerCustomerAbbrechen($customer);
        });
    }
}
