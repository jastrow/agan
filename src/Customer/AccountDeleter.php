<?php

declare(strict_types=1);

namespace App\Customer;

use App\Entity\Customer;
use App\Order\OrderCanceler;
use App\Repository\CartRepository;
use App\Repository\ResetPasswordRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RevokeRefreshTokenManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Soft delete: the record with ID and email stays (reactivation via registration),
 * a running order is canceled (reservations released), all refresh tokens and open reset links
 * are invalidated in the same transaction.
 */
final readonly class AccountDeleter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private RevokeRefreshTokenManagerInterface $refreshTokenRevoker,
        private ResetPasswordRequestRepository $resetPasswordRequestRepository,
        private CartRepository $cartRepository,
        private OrderCanceler $orderCanceler,
    ) {
    }

    public function delete(Customer $customer): void
    {
        $this->entityManager->wrapInTransaction(function () use ($customer): void {
            $customer->markDeleted($this->clock->now());
            $this->refreshTokenRevoker->revokeAllForUser($customer);
            $this->resetPasswordRequestRepository->removeAllForCustomer($customer);
            $this->cartRepository->clearForCustomer($customer);
            $this->orderCanceler->cancelInProgressForCustomer($customer);
        });
    }
}
