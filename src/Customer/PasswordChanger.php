<?php

declare(strict_types=1);

namespace App\Customer;

use App\Entity\Customer;
use App\Repository\ResetPasswordRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RevokeRefreshTokenManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Sets a new password, logs out all sessions (refresh tokens) and invalidates open
 * reset links, atomically in one transaction.
 */
final readonly class PasswordChanger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
        private RevokeRefreshTokenManagerInterface $refreshTokenRevoker,
        private ResetPasswordRequestRepository $resetPasswordRequestRepository,
    ) {
    }

    public function change(Customer $customer, string $newPlainPassword): void
    {
        $passwordHash = $this->passwordHasherFactory->getPasswordHasher(Customer::class)->hash($newPlainPassword);

        $this->entityManager->wrapInTransaction(function () use ($customer, $passwordHash): void {
            $customer->changePassword($passwordHash);
            $this->refreshTokenRevoker->revokeAllForUser($customer);
            $this->resetPasswordRequestRepository->removeAllForCustomer($customer);
        });
    }
}
