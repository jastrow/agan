<?php

declare(strict_types=1);

namespace App\Customer;

use App\Api\Problem\Violations;
use App\Api\V1\Request\UpdateProfileRequest;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Übernimmt die gesendeten Profilfelder. Eine echte E-Mail-Änderung wird erst nach allen Prüfungen
 * als pendingEmail gespeichert und an die neue Adresse zur Bestätigung geschickt.
 */
final readonly class ProfileUpdater
{
    private const string PASSWORD_MISSING_MESSAGE = 'Aktuelles Passwort fehlt';
    private const string PASSWORD_WRONG_MESSAGE = 'Aktuelles Passwort ist falsch';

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
     * @throws TooManyRequestsHttpException bei mehr als der erlaubten Anzahl E-Mail-Änderungen
     * @throws ValidationFailedException    bei fehlendem/falschem Passwort oder vergebener E-Mail
     */
    public function update(Customer $customer, UpdateProfileRequest $request): void
    {
        $newEmail = $this->requestedEmailChange(customer: $customer, request: $request);
        if ($newEmail !== null) {
            $this->consumeEmailChangeLimit($customer);
            $this->assertEmailChangeAllowed(customer: $customer, request: $request, newEmail: $newEmail);
        }

        $customer->updateProfile(
            salutation: isset($request->salutation)
                ? Salutation::from($request->salutation)
                : $customer->getSalutation(),
            firstName: $request->firstName ?? $customer->getFirstName(),
            lastName: $request->lastName ?? $customer->getLastName(),
            birthday: isset($request->birthday)
                ? BirthdayParser::parse($request->birthday)
                : $customer->getBirthday(),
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
    private function requestedEmailChange(Customer $customer, UpdateProfileRequest $request): ?string
    {
        if (!isset($request->email)) {
            return null;
        }

        $normalizedEmail = EmailNormalizer::normalize($request->email);

        return $normalizedEmail === $customer->getEmail() ? null : $normalizedEmail;
    }

    private function consumeEmailChangeLimit(Customer $customer): void
    {
        $rateLimit = $this->emailChangeLimiter->create($customer->getId()->toRfc4122())->consume();
        if ($rateLimit->isAccepted()) {
            return;
        }

        throw new TooManyRequestsHttpException(
            max(0, $rateLimit->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp()),
        );
    }

    /**
     * Passwort zuerst: Ohne gültiges Passwort verrät die Antwort nicht, ob eine Adresse vergeben ist.
     */
    private function assertEmailChangeAllowed(
        Customer $customer,
        UpdateProfileRequest $request,
        string $newEmail,
    ): void {
        $currentPassword = $request->currentPassword ?? '';
        if ($currentPassword === '') {
            throw Violations::single(field: 'currentPassword', message: self::PASSWORD_MISSING_MESSAGE);
        }

        $passwordHasher = $this->passwordHasherFactory->getPasswordHasher(Customer::class);
        if (!$passwordHasher->verify(hashedPassword: $customer->getPassword(), plainPassword: $currentPassword)) {
            throw Violations::single(field: 'currentPassword', message: self::PASSWORD_WRONG_MESSAGE);
        }

        if ($this->customerRepository->isEmailTaken($newEmail)) {
            throw EmailAlreadyTaken::violation();
        }
    }
}
