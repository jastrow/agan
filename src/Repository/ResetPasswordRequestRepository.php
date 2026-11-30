<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\ResetPasswordRequest;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordRequestInterface;
use SymfonyCasts\Bundle\ResetPassword\Persistence\Repository\ResetPasswordRequestRepositoryTrait;
use SymfonyCasts\Bundle\ResetPassword\Persistence\ResetPasswordRequestRepositoryInterface;

/**
 * @extends ServiceEntityRepository<ResetPasswordRequest>
 *
 * @implements ResetPasswordRequestRepositoryInterface<Customer>
 */
final class ResetPasswordRequestRepository extends ServiceEntityRepository implements
    ResetPasswordRequestRepositoryInterface
{
    /** @use ResetPasswordRequestRepositoryTrait<Customer> */
    use ResetPasswordRequestRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ResetPasswordRequest::class);
    }

    /**
     * @param Customer $user
     */
    public function createResetPasswordRequest(
        object $user,
        \DateTimeInterface $expiresAt,
        string $selector,
        string $hashedToken,
    ): ResetPasswordRequestInterface {
        return new ResetPasswordRequest(
            user: $user,
            expiresAt: $expiresAt,
            selector: $selector,
            hashedToken: $hashedToken,
        );
    }

    /**
     * Entfernt alle offenen Anforderungen eines Customers (Passwortwechsel, Konto löschen).
     */
    public function removeAllForCustomer(Customer $customer): void
    {
        $this->removeRequests($customer);
    }
}
