<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Problem;

use App\Api\Problem\CustomerProblemMapper;
use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Customer\Exception\CurrentPasswordInvalid;
use App\Customer\Exception\EmailAlreadyTaken;
use App\Customer\Exception\EmailChangeLimitExceeded;
use App\Customer\Exception\EmailVerificationFailed;
use App\Customer\Exception\EmailVerificationFailureReason;
use App\Customer\Exception\PasswordResetFailed;
use App\Customer\Exception\PasswordResetFailureReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class CustomerProblemMapperTest extends TestCase
{
    public function testEmailAlreadyTakenBecomes422WithEmailViolation(): void
    {
        $body = $this->body(new EmailAlreadyTaken(), Response::HTTP_UNPROCESSABLE_ENTITY);

        self::assertSame('/problems/validation-failed', $body['type']);
        self::assertSame([['field' => 'email', 'message' => 'E-Mail bereits vergeben']], $body['violations']);
    }

    public function testCurrentPasswordMissingAndWrongBecome422OnFieldCurrentPassword(): void
    {
        $missing = $this->body(CurrentPasswordInvalid::missing(), Response::HTTP_UNPROCESSABLE_ENTITY);
        $wrong = $this->body(CurrentPasswordInvalid::wrong(), Response::HTTP_UNPROCESSABLE_ENTITY);

        self::assertSame(
            [['field' => 'currentPassword', 'message' => 'Aktuelles Passwort fehlt']],
            $missing['violations'],
        );
        self::assertSame(
            [['field' => 'currentPassword', 'message' => 'Aktuelles Passwort ist falsch']],
            $wrong['violations'],
        );
    }

    public function testEmailChangeLimitBecomes429WithRetryAfter(): void
    {
        $response = $this->response(new EmailChangeLimitExceeded(retryAfterSeconds: 1234));

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        self::assertSame('1234', $response->headers->get('Retry-After'));
        self::assertStringContainsString('/problems/too-many-requests', (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{EmailVerificationFailureReason, string}>
     */
    public static function verificationReasons(): iterable
    {
        yield 'invalid' => [EmailVerificationFailureReason::InvalidLink, '/problems/verification-link-invalid'];
        yield 'expired' => [EmailVerificationFailureReason::ExpiredLink, '/problems/verification-link-expired'];
        yield 'superseded' => [
            EmailVerificationFailureReason::SupersededLink,
            '/problems/verification-link-superseded',
        ];
        yield 'deleted' => [EmailVerificationFailureReason::AccountDeleted, '/problems/verification-account-deleted'];
        yield 'taken' => [EmailVerificationFailureReason::EmailAlreadyTaken, '/problems/email-already-taken'];
    }

    #[DataProvider('verificationReasons')]
    public function testEachVerificationReasonHasOwnProblemType(
        EmailVerificationFailureReason $reason,
        string $type,
    ): void {
        $exception = match ($reason) {
            EmailVerificationFailureReason::InvalidLink => EmailVerificationFailed::invalidLink(),
            EmailVerificationFailureReason::ExpiredLink => EmailVerificationFailed::expiredLink(),
            EmailVerificationFailureReason::SupersededLink => EmailVerificationFailed::supersededLink(),
            EmailVerificationFailureReason::AccountDeleted => EmailVerificationFailed::accountDeleted(),
            EmailVerificationFailureReason::EmailAlreadyTaken => EmailVerificationFailed::emailAlreadyTaken(),
        };

        self::assertSame($reason, $exception->reason());
        self::assertSame($type, $this->body($exception, Response::HTTP_BAD_REQUEST)['type']);
    }

    /**
     * @return iterable<string, array{PasswordResetFailureReason, string}>
     */
    public static function resetReasons(): iterable
    {
        yield 'invalid' => [PasswordResetFailureReason::InvalidToken, '/problems/reset-token-invalid'];
        yield 'expired' => [PasswordResetFailureReason::ExpiredToken, '/problems/reset-token-expired'];
    }

    #[DataProvider('resetReasons')]
    public function testEachResetReasonHasOwnProblemType(PasswordResetFailureReason $reason, string $type): void
    {
        $exception = match ($reason) {
            PasswordResetFailureReason::InvalidToken => PasswordResetFailed::invalidToken(),
            PasswordResetFailureReason::ExpiredToken => PasswordResetFailed::expiredToken(),
        };

        self::assertSame($reason, $exception->reason());
        self::assertSame($type, $this->body($exception, Response::HTTP_BAD_REQUEST)['type']);
    }

    public function testForeignExceptionIsNotMapped(): void
    {
        $mapper = new CustomerProblemMapper(new ProblemDetailsResponseFactory());

        self::assertNull($mapper->toResponse(new \Exception()));
    }

    private function response(\Throwable $exception): Response
    {
        $response = (new CustomerProblemMapper(new ProblemDetailsResponseFactory()))->toResponse($exception);
        self::assertInstanceOf(Response::class, $response);

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(\Throwable $exception, int $status): array
    {
        $response = $this->response($exception);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));

        return (array) json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
