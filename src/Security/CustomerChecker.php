<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Customer;
use App\Security\Exception\AccountNotActive;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Nur bestätigte, nicht gelöschte Customer melden sich an – bei Login, JWT und Refresh.
 */
final readonly class CustomerChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof Customer) {
            return;
        }

        if ($user->isVerified() && !$user->isDeleted()) {
            return;
        }

        $exception = new AccountNotActive();
        $exception->setUser($user);

        throw $exception;
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
