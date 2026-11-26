<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\Exception\AdminMisconfigured;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Ein UUID-Username würde Admin und Customer (JWT-Claim = Customer-UUID) verwechselbar machen.
 */
final readonly class AdminChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!Uuid::isValid($user->getUserIdentifier())) {
            return;
        }

        $exception = new AdminMisconfigured();
        $exception->setUser($user);

        throw $exception;
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
