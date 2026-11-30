<?php

declare(strict_types=1);

namespace App\Api\Problem;

use App\Customer\Exception\CurrentPasswordInvalid;
use App\Customer\Exception\EmailAlreadyTaken;
use App\Customer\Exception\EmailChangeLimitExceeded;
use App\Customer\Exception\EmailVerificationFailed;
use App\Customer\Exception\EmailVerificationFailureReason;
use App\Customer\Exception\PasswordResetFailed;
use App\Customer\Exception\PasswordResetFailureReason;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Bildet die Domänen-Exceptions von App\Customer auf Problem Details ab (die Domäne kennt die API nicht).
 */
final readonly class CustomerProblemMapper
{
    public function __construct(private ProblemDetailsResponseFactory $responseFactory)
    {
    }

    public function antwort(\Throwable $exception): ?Response
    {
        return match (true) {
            $exception instanceof EmailAlreadyTaken => $this->feldfehler(
                field: EmailAlreadyTaken::FIELD,
                message: $exception->getMessage(),
            ),
            $exception instanceof CurrentPasswordInvalid => $this->feldfehler(
                field: CurrentPasswordInvalid::FIELD,
                message: $exception->getMessage(),
            ),
            $exception instanceof EmailChangeLimitExceeded => $this->responseFactory->fromProblemType(
                problemType: ProblemType::TooManyRequests,
                headers: ['Retry-After' => (string) $exception->retryAfterSeconds],
            ),
            $exception instanceof EmailVerificationFailed => $this->responseFactory->fromProblemType(
                match ($exception->reason()) {
                    EmailVerificationFailureReason::InvalidLink => ProblemType::VerificationLinkInvalid,
                    EmailVerificationFailureReason::ExpiredLink => ProblemType::VerificationLinkExpired,
                    EmailVerificationFailureReason::SupersededLink => ProblemType::VerificationLinkSuperseded,
                    EmailVerificationFailureReason::AccountDeleted => ProblemType::VerificationAccountDeleted,
                    EmailVerificationFailureReason::EmailAlreadyTaken => ProblemType::EmailAlreadyTaken,
                },
            ),
            $exception instanceof PasswordResetFailed => $this->responseFactory->fromProblemType(
                match ($exception->reason()) {
                    PasswordResetFailureReason::InvalidToken => ProblemType::ResetTokenInvalid,
                    PasswordResetFailureReason::ExpiredToken => ProblemType::ResetTokenExpired,
                },
            ),
            default => null,
        };
    }

    private function feldfehler(string $field, string $message): Response
    {
        return $this->responseFactory->fromViolations(new ConstraintViolationList([
            new ConstraintViolation(
                message: $message,
                messageTemplate: $message,
                parameters: [],
                root: null,
                propertyPath: $field,
                invalidValue: null,
            ),
        ]));
    }
}
