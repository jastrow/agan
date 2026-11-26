<?php

declare(strict_types=1);

namespace App\Security;

use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Api\Problem\ProblemType;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Fehlendes, ungültiges oder abgelaufenes Access-Token (inkl. gesperrtem Konto) als Problem Details.
 */
#[AsEventListener(event: Events::JWT_NOT_FOUND)]
#[AsEventListener(event: Events::JWT_INVALID)]
#[AsEventListener(event: Events::JWT_EXPIRED)]
final readonly class JwtProblemDetailsListener
{
    public function __construct(private ProblemDetailsResponseFactory $responseFactory)
    {
    }

    public function __invoke(AuthenticationFailureEvent $event): void
    {
        $event->setResponse($this->responseFactory->fromProblemType(ProblemType::AuthenticationRequired));
    }
}
