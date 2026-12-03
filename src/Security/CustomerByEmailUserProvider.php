<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Customer;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\EntityUserProvider;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Login provider (`CustomerRepository::loadUserByIdentifier`). The firewall `main` also asks this provider
 * on session refresh (via `form_login`); deleted customers must not "slip through" there,
 * otherwise a second session would stay logged in after deletion.
 *
 * @extends EntityUserProvider<Customer>
 */
final class CustomerByEmailUserProvider extends EntityUserProvider
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, classOrAlias: Customer::class);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        $refreshed = parent::refreshUser($user);

        if ($refreshed->isDeleted()) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($refreshed->getUserIdentifier());

            throw $exception;
        }

        return $refreshed;
    }
}
