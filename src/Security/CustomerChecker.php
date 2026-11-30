<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Customer;
use App\Security\Exception\AccountNotActive;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Nur bestätigte, nicht gelöschte Customer melden sich an – bei Login, JWT und Refresh.
 */
final readonly class CustomerChecker implements UserCheckerInterface
{
    public function __construct(
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof Customer) {
            return;
        }

        $demoAusserhalbDev = 'dev' !== $this->environment
            && \in_array(needle: $user->getUserIdentifier(), haystack: DemoZugang::CUSTOMER_IDS, strict: true);

        if (!$demoAusserhalbDev && $user->isVerified() && !$user->isDeleted()) {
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
