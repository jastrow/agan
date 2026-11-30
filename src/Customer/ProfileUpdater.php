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
 * Übernimmt die gesendeten Profilfelder. Eine echte E-Mail-Änderung wird erst nach allen Prüfungen
 * als pendingEmail gespeichert und an die neue Adresse zur Bestätigung geschickt.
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
     * @throws EmailChangeLimitExceeded bei mehr als der erlaubten Anzahl E-Mail-Änderungen
     * @throws CurrentPasswordInvalid   bei fehlendem/falschem aktuellem Passwort
     * @throws EmailAlreadyTaken        wenn die neue E-Mail vergeben ist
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
        // Speichert Profil, pendingEmail und neue Nonce in einem flush und verschickt danach die Mail.
        $this->emailVerificationSender->sendForEmailChange($customer);
    }

    /**
     * Gleiche Adresse in anderer Schreibweise ist keine Änderung (kein Passwort, keine Mail).
     */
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

    /**
     * Passwort zuerst: Ohne gültiges Passwort verrät die Antwort nicht, ob eine Adresse vergeben ist.
     */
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
