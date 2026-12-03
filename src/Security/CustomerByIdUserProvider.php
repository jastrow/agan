<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * JWT claim `username` and refresh token contain the customer UUID. Foreign identifiers
 * (e.g. future admin tokens) are "not found" here instead of causing a database error.
 *
 * @implements UserProviderInterface<Customer>
 */
final readonly class CustomerByIdUserProvider implements UserProviderInterface
{
    public function __construct(private CustomerRepository $customers)
    {
    }

    public function loadUserByIdentifier(string $identifier): Customer
    {
        if (!Uuid::isValid($identifier)) {
            throw $this->notFound($identifier);
        }

        return $this->customers->find(Uuid::fromString($identifier)) ?? throw $this->notFound($identifier);
    }

    public function refreshUser(UserInterface $user): Customer
    {
        if (!$user instanceof Customer) {
            throw new UnsupportedUserException(sprintf('Unsupported user class "%s".', $user::class));
        }

        $current = $this->loadUserByIdentifier($user->getUserIdentifier());

        // Deleted customers: session and REMEMBERME become invalid (loadUserByIdentifier stays for the checker).
        if ($current->isDeleted()) {
            throw $this->notFound($user->getUserIdentifier());
        }

        return $current;
    }

    public function supportsClass(string $class): bool
    {
        return Customer::class === $class || is_subclass_of(object_or_class: $class, class: Customer::class);
    }

    private function notFound(string $identifier): UserNotFoundException
    {
        $exception = new UserNotFoundException();
        $exception->setUserIdentifier($identifier);

        return $exception;
    }
}
