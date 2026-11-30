<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\Exception\AdminMisconfigured;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Demo-Hash außerhalb dev und UUID-Username werden abgelehnt (gleiche generische 401).
 * Ein UUID-Username würde Admin und Customer (JWT-Claim = Customer-UUID) verwechselbar machen.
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
        $demoAusserhalbDev = 'dev' !== $this->environment && $user instanceof PasswordAuthenticatedUserInterface
            && DemoZugang::ADMIN_PASSWORD_HASH === $user->getPassword();

        if (!$demoAusserhalbDev && !Uuid::isValid($user->getUserIdentifier())) {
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
