<?php

declare(strict_types=1);

namespace App\Customer;

use App\Api\V1\Request\VerifyEmailRequest;
use App\Customer\Exception\EmailVerificationFailed;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Routing\FrontendUrlContext;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Uuid;
use SymfonyCasts\Bundle\VerifyEmail\Exception\ExpiredSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\InvalidSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\WrongEmailVerifyException;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Prüft einen Bestätigungslink (Signatur, Ablauf, Adresse, Nonce, Kontostatus) und bestätigt die Adresse.
 */
final readonly class EmailVerificationConfirmer
{
    private const string VERIFICATION_ROUTE = 'web_email_verification';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomerRepository $customerRepository,
        private VerifyEmailHelperInterface $verifyEmailHelper,
        private FrontendUrlContext $frontendUrlContext,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * @throws EmailVerificationFailed
     */
    public function confirm(VerifyEmailRequest $request): void
    {
        $customer = $this->customerRepository->find(Uuid::fromString($request->id))
            ?? throw EmailVerificationFailed::invalidLink();
        $purpose = EmailVerificationPurpose::from($request->purpose);

        $this->validateSignedLink($request, $customer, $this->addressToVerify($customer, $purpose));

        $currentNonce = $customer->getVerificationNonce();
        if ($currentNonce === null || !hash_equals($currentNonce, $request->nonce)) {
            throw EmailVerificationFailed::supersededLink();
        }

        if ($customer->isDeleted()) {
            throw EmailVerificationFailed::accountDeleted();
        }

        match ($purpose) {
            EmailVerificationPurpose::Registration => $this->confirmRegistration($customer),
            EmailVerificationPurpose::EmailChange => $this->confirmEmailChange($customer),
        };
    }

    private function confirmRegistration(Customer $customer): void
    {
        $customer->confirmRegistration();
        $this->entityManager->flush();
    }

    /**
     * Adresse kann seit dem Versand des Links vergeben worden sein; dann verfällt die ausstehende Änderung.
     *
     * @throws EmailVerificationFailed
     */
    private function confirmEmailChange(Customer $customer): void
    {
        $pendingEmail = $customer->getPendingEmail() ?? throw EmailVerificationFailed::supersededLink();

        if ($this->customerRepository->isEmailTaken($pendingEmail)) {
            $customer->discardPendingEmail();
            $this->entityManager->flush();

            throw EmailVerificationFailed::emailAlreadyTaken();
        }

        $customer->confirmEmailChange();

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Paralleler Request hat die Adresse zwischen Prüfung und flush belegt.
            $this->customerRepository->discardPendingEmail($customer->getId());

            throw EmailVerificationFailed::emailAlreadyTaken();
        }
    }

    private function addressToVerify(Customer $customer, EmailVerificationPurpose $purpose): string
    {
        return match ($purpose) {
            EmailVerificationPurpose::Registration => $customer->getEmail(),
            EmailVerificationPurpose::EmailChange => $customer->getPendingEmail()
                ?? throw EmailVerificationFailed::supersededLink(),
        };
    }

    private function validateSignedLink(VerifyEmailRequest $request, Customer $customer, string $address): void
    {
        try {
            $this->verifyEmailHelper->validateEmailConfirmationFromRequest(
                Request::create($this->reconstructSignedUrl($request)),
                $customer->getId()->toRfc4122(),
                $address,
            );
        } catch (InvalidSignatureException) {
            throw EmailVerificationFailed::invalidLink();
        } catch (ExpiredSignatureException) {
            throw EmailVerificationFailed::expiredLink();
        } catch (WrongEmailVerifyException) {
            throw EmailVerificationFailed::supersededLink();
        }
    }

    /**
     * Gleiche Basis-URL wie beim Erzeugen (DEFAULT_URI), sonst passt die Signatur nie.
     */
    private function reconstructSignedUrl(VerifyEmailRequest $request): string
    {
        return $this->frontendUrlContext->run(
            fn (): string => $this->urlGenerator->generate(
                self::VERIFICATION_ROUTE,
                [
                    'id' => $request->id,
                    'purpose' => $request->purpose,
                    'nonce' => $request->nonce,
                    'expires' => $request->expires,
                    'token' => $request->token,
                    'signature' => $request->signature,
                ],
                UrlGeneratorInterface::ABSOLUTE_URL,
            ),
        );
    }
}
