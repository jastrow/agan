<?php

declare(strict_types=1);

namespace App\Security;

use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Api\Problem\ProblemType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

/**
 * Unbekanntes, abgelaufenes oder fehlendes Refresh-Token sowie gesperrtes Konto: immer dieselbe 401.
 */
final readonly class RefreshTokenFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(private ProblemDetailsResponseFactory $responseFactory)
    {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->responseFactory->fromProblemType(ProblemType::RefreshTokenInvalid);
    }
}
