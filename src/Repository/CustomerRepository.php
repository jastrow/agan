<?php

declare(strict_types=1);

namespace App\Repository;

use App\Customer\EmailNormalizer;
use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Customer>
 */
final class CustomerRepository extends ServiceEntityRepository implements UserLoaderInterface, PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Customer::class);
    }

    /**
     * Login-Feld ist die aktuelle E-Mail; eine ausstehende E-Mail (pendingEmail) meldet nie an.
     */
    public function loadUserByIdentifier(string $identifier): ?Customer
    {
        return $this->findOneByEmail($identifier);
    }

    /**
     * Findet auch gelöschte Customer (für Reaktivierung und Eindeutigkeit).
     */
    public function findOneByEmail(string $email): ?Customer
    {
        return $this->findOneBy(['email' => EmailNormalizer::normalize($email)]);
    }

    /**
     * Prüft nur die aktuelle E-Mail (aktive und gelöschte Konten), nie eine ausstehende E-Mail.
     */
    public function isEmailTaken(string $email): bool
    {
        return $this->count(['email' => EmailNormalizer::normalize($email)]) > 0;
    }

    /**
     * Direkt per DBAL: nach einer UniqueConstraintViolation ist der EntityManager geschlossen.
     */
    public function discardPendingEmail(Uuid $customerId): void
    {
        $this->getEntityManager()->getConnection()->update(
            table: 'customer',
            data: ['pending_email' => null, 'verification_nonce' => null],
            criteria: ['id' => $customerId->toRfc4122()],
        );
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof Customer) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->changePassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
