<?php

declare(strict_types=1);

namespace App\Security;

use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Api\Problem\ProblemType;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\PeekableRequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

/**
 * Einheitliche Antwort für jeden fehlgeschlagenen Login (falsches Passwort, unbekannt, unbestätigt,
 * gelöscht), damit der Kontostatus nicht erkennbar ist. Nur die Drosselung meldet sich als 429.
 */
final readonly class LoginFailureHandler implements AuthenticationFailureHandlerInterface
{
    private const int MIN_RETRY_AFTER_SECONDS = 1;

    public function __construct(
        private ProblemDetailsResponseFactory $responseFactory,
        // Limiter des login_throttling der Firewall api_login (security.yaml); die Exception kennt nur Minuten.
        #[Autowire(service: 'security.login_throttling.api_login.limiter')]
        private PeekableRequestRateLimiterInterface $loginLimiter,
        private ClockInterface $clock,
    ) {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if ($exception instanceof TooManyLoginAttemptsAuthenticationException) {
            return $this->responseFactory->fromProblemType(
                problemType: ProblemType::TooManyRequests,
                headers: ['Retry-After' => (string) $this->retryAfterSeconds($request)],
            );
        }

        return $this->responseFactory->fromProblemType(ProblemType::LoginFailed);
    }

    private function retryAfterSeconds(Request $request): int
    {
        $retryAfter = $this->loginLimiter->peek($request)->getRetryAfter();

        return max(self::MIN_RETRY_AFTER_SECONDS, $retryAfter->getTimestamp() - $this->clock->now()->getTimestamp());
    }
}
