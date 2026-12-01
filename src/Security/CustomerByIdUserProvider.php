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
 * JWT-Claim `username` und Refresh-Token enthalten die Customer-UUID. Fremde Identifier
 * (z. B. künftige Admin-Tokens) sind hier „nicht gefunden“ statt eines Datenbankfehlers.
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

        $aktuell = $this->loadUserByIdentifier($user->getUserIdentifier());

        // Gelöschte Customer: Session und REMEMBERME werden ungültig (loadUserByIdentifier bleibt für den Checker).
        if ($aktuell->isDeleted()) {
            throw $this->notFound($user->getUserIdentifier());
        }

        return $aktuell;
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
