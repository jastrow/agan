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
 * Versendet Bestätigungslinks auf die Frontend-Seite /registrierung/bestaetigen.
 * Jeder Versand erzeugt eine neue Nonce; ältere Links werden damit ungültig.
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

    /**
     * Bestätigt die ausstehende Adresse (pendingEmail); die Mail geht nur an diese neue Adresse.
     */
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
     * Sendet nur an unbestätigte, nicht gelöschte Customer (Spalte email, nie pendingEmail).
     * Sonst still, damit die Antwort nicht verrät, ob ein Konto existiert.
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
