<?php

declare(strict_types=1);

namespace App\Customer;

use App\Customer\Mail\CustomerMailer;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Routing\FrontendUrlContext;
use Doctrine\ORM\EntityManagerInterface;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Sends confirmation links to the frontend page /registrierung/bestaetigen.
 * Every send creates a new nonce; older links thereby become invalid.
 */
final readonly class EmailVerificationSender
{
    private const string VERIFICATION_ROUTE = 'web_email_verification';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomerRepository $customerRepository,
        private VerifyEmailHelperInterface $verifyEmailHelper,
        private FrontendUrlContext $frontendUrlContext,
        private CustomerMailer $customerMailer,
    ) {
    }

    public function sendForRegistration(Customer $customer): void
    {
        $this->send(
            customer: $customer,
            addressToVerify: $customer->getEmail(),
            purpose: EmailVerificationPurpose::Registration,
        );
    }

    /** Confirms the pending address (pendingEmail); the mail goes only to this new address. */
    public function sendForEmailChange(Customer $customer): void
    {
        $pendingEmail = $customer->getPendingEmail()
            ?? throw new \LogicException('Keine ausstehende E-Mail-Änderung zum Versenden.');

        $this->send(
            customer: $customer,
            addressToVerify: $pendingEmail,
            purpose: EmailVerificationPurpose::EmailChange,
        );
    }

    /**
     * Sends only to unconfirmed, non-deleted customers (column email, never pendingEmail).
     * Otherwise silent so that the response does not reveal whether an account exists.
     */
    public function resend(string $email): void
    {
        $customer = $this->customerRepository->findOneByEmail($email);
        if ($customer === null || $customer->isVerified() || $customer->isDeleted()) {
            return;
        }

        $this->sendForRegistration($customer);
    }

    private function send(Customer $customer, string $addressToVerify, EmailVerificationPurpose $purpose): void
    {
        $nonce = $customer->startEmailVerification();
        $this->entityManager->flush();

        $customerId = $customer->getId()->toRfc4122();
        $signature = $this->frontendUrlContext->run(
            fn (): VerifyEmailSignatureComponents => $this->verifyEmailHelper->generateSignature(
                routeName: self::VERIFICATION_ROUTE,
                userId: $customerId,
                userEmail: $addressToVerify,
                extraParams: ['id' => $customerId, 'purpose' => $purpose->value, 'nonce' => $nonce],
            ),
        );

        $this->customerMailer->sendEmailVerification(recipient: $addressToVerify, signature: $signature);
    }
}
