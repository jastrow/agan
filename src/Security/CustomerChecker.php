<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Customer;
use App\Security\Exception\AccountNotActive;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Only confirmed, non-deleted customers log in – on login, JWT and refresh. */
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

        $demoOutsideDev = 'dev' !== $this->environment
            && \in_array(needle: $user->getUserIdentifier(), haystack: DemoAccess::CUSTOMER_IDS, strict: true);

        if (!$demoOutsideDev && $user->isVerified() && !$user->isDeleted()) {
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
