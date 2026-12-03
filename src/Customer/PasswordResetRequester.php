<?php

declare(strict_types=1);

namespace App\Customer;

use App\Customer\Mail\CustomerMailer;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Routing\FrontendUrlContext;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\TooManyPasswordRequestsException;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Sends a link to the frontend page /passwort-zuruecksetzen.
 * Unknown, unconfirmed, deleted or throttled requests stay silent
 * so that the response does not reveal whether an account exists.
 */
final readonly class PasswordResetRequester
{
    private const string RESET_ROUTE = 'web_password_reset';

    /**
     * @param ResetPasswordHelperInterface<Customer> $resetPasswordHelper
     */
    public function __construct(
        private CustomerRepository $customerRepository,
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private FrontendUrlContext $frontendUrlContext,
        private UrlGeneratorInterface $urlGenerator,
        private CustomerMailer $customerMailer,
    ) {
    }

    public function request(string $email): void
    {
        $customer = $this->customerRepository->findOneByEmail($email);
        if ($customer === null || !$customer->isVerified() || $customer->isDeleted()) {
            return;
        }

        try {
            $resetToken = $this->resetPasswordHelper->generateResetToken($customer);
        } catch (TooManyPasswordRequestsException) {
            return;
        }

        $resetUrl = $this->frontendUrlContext->run(
            fn (): string => $this->urlGenerator->generate(
                name: self::RESET_ROUTE,
                parameters: ['token' => $resetToken->getToken()],
                referenceType: UrlGeneratorInterface::ABSOLUTE_URL,
            ),
        );

        $this->customerMailer->sendPasswordReset(
            recipient: $customer->getEmail(),
            resetUrl: $resetUrl,
            validMinutes: intdiv(num1: $this->resetPasswordHelper->getTokenLifetime(), num2: 60),
        );
    }
}
