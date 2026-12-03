<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\Exception\AdminMisconfigured;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Demo hash outside dev and UUID usernames are rejected (same generic 401).
 * A UUID username would make admin and customer (JWT claim = customer UUID) confusable.
 */
final readonly class AdminChecker implements UserCheckerInterface
{
    public function __construct(
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function checkPreAuth(UserInterface $user): void
    {
        $demoOutsideDev = 'dev' !== $this->environment && $user instanceof PasswordAuthenticatedUserInterface
            && DemoAccess::ADMIN_PASSWORD_HASH === $user->getPassword();

        if (!$demoOutsideDev && !Uuid::isValid($user->getUserIdentifier())) {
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
