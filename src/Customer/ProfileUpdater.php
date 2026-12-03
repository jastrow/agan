<?php

declare(strict_types=1);

namespace App\Customer;

use App\Customer\Exception\CurrentPasswordInvalid;
use App\Customer\Exception\EmailAlreadyTaken;
use App\Customer\Exception\EmailChangeLimitExceeded;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Applies the sent profile fields. A real email change is stored as pendingEmail only after all checks
 * and sent to the new address for confirmation.
 */
final readonly class ProfileUpdater
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomerRepository $customerRepository,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
        private EmailVerificationSender $emailVerificationSender,
        #[Target('email_change')]
        private RateLimiterFactoryInterface $emailChangeLimiter,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws EmailChangeLimitExceeded if more than the allowed number of email changes
     * @throws CurrentPasswordInvalid   if the current password is missing/wrong
     * @throws EmailAlreadyTaken        if the new email is taken
     */
    public function update(Customer $customer, ProfileChange $change): void
    {
        $newEmail = $this->requestedEmailChange(customer: $customer, change: $change);
        if ($newEmail !== null) {
            $this->consumeEmailChangeLimit($customer);
            $this->assertEmailChangeAllowed(customer: $customer, change: $change, newEmail: $newEmail);
        }

        $customer->updateProfile(
            salutation: $change->salutation ?? $customer->getSalutation(),
            firstName: $change->firstName ?? $customer->getFirstName(),
            lastName: $change->lastName ?? $customer->getLastName(),
            birthday: $change->birthday ?? $customer->getBirthday(),
        );

        if ($newEmail === null) {
            $this->entityManager->flush();

            return;
        }

        $customer->requestEmailChange($newEmail);
        // Saves profile, pendingEmail and new nonce in one flush and sends the mail afterwards.
        $this->emailVerificationSender->sendForEmailChange($customer);
    }

    /** The same address in a different spelling is not a change (no password, no mail). */
    private function requestedEmailChange(Customer $customer, ProfileChange $change): ?string
    {
        if ($change->email === null) {
            return null;
        }

        $normalizedEmail = EmailNormalizer::normalize($change->email);

        return $normalizedEmail === $customer->getEmail() ? null : $normalizedEmail;
    }

    private function consumeEmailChangeLimit(Customer $customer): void
    {
        $rateLimit = $this->emailChangeLimiter->create($customer->getId()->toRfc4122())->consume();
        if ($rateLimit->isAccepted()) {
            return;
        }

        $retryAfterSeconds = $rateLimit->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp();

        throw new EmailChangeLimitExceeded(retryAfterSeconds: max(0, $retryAfterSeconds));
    }

    /** Password first: without a valid password the response does not reveal whether an address is taken. */
    private function assertEmailChangeAllowed(
        Customer $customer,
        ProfileChange $change,
        string $newEmail,
    ): void {
        $currentPassword = $change->currentPassword ?? '';
        if ($currentPassword === '') {
            throw CurrentPasswordInvalid::missing();
        }

        $passwordHasher = $this->passwordHasherFactory->getPasswordHasher(Customer::class);
        if (!$passwordHasher->verify(hashedPassword: $customer->getPassword(), plainPassword: $currentPassword)) {
            throw CurrentPasswordInvalid::wrong();
        }

        if ($this->customerRepository->isEmailTaken($newEmail)) {
            throw new EmailAlreadyTaken();
        }
    }
}
