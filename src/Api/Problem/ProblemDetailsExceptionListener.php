<?php

declare(strict_types=1);

namespace App\Api\Problem;

use App\Ware\GeloeschtesStammdatum;
use App\Ware\WareGesperrt;
use App\Ware\WareVerkauft;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Wandelt jede Exception unter /api in Problem Details um.
 *
 * Priorität -64: nach dem Logging des ErrorListener (0), vor dessen HTML-/JSON-Fehlerseite (-128).
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -64)]
final readonly class ProblemDetailsExceptionListener
{
    private const string API_PATH_PATTERN = '#^/api(/|$)#';

    public function __construct(
        private ProblemDetailsResponseFactory $responseFactory,
        private CustomerProblemMapper $customerProblemMapper,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (preg_match(pattern: self::API_PATH_PATTERN, subject: $event->getRequest()->getPathInfo()) !== 1) {
            return;
        }

        $event->setResponse($this->createResponse($event->getThrowable()));
    }

    private function createResponse(\Throwable $exception): Response
    {
        $domaenenProblem = $this->domaenenProblem($exception);
        if ($domaenenProblem !== null) {
            return $domaenenProblem;
        }

        if ($exception instanceof ProblemDetailsErweiterungInterface) {
            return $this->responseFactory->fromProblemType(
                problemType: $exception->getProblemType(),
                extensions: $exception->getProblemErweiterungen(),
            );
        }

        if ($exception instanceof ProblemDetailsExceptionInterface) {
            return $this->responseFactory->fromProblemType($exception->getProblemType());
        }

        if ($exception instanceof OptimisticLockException) {
            return $this->responseFactory->fromProblemType(ProblemType::RevisionConflict);
        }

        // Entsteht nur durch parallele Requests, nachdem UniqueEntity bestanden hat (TOCTOU).
        if ($exception instanceof UniqueConstraintViolationException) {
            return $this->responseFactory->fromProblemType(ProblemType::ConcurrentModification);
        }

        if ($exception instanceof GeloeschtesStammdatum) {
            return $this->responseFactory->fromViolations($exception->violations());
        }

        $validationFailed = $this->findValidationFailure($exception);
        if ($validationFailed !== null) {
            return $this->responseFactory->fromViolations($validationFailed->getViolations());
        }

        if ($exception instanceof TooManyRequestsHttpException) {
            return $this->responseFactory->fromProblemType(
                problemType: ProblemType::TooManyRequests,
                headers: $exception->getHeaders(),
            );
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $this->responseFactory->fromStatus(
                status: $exception->getStatusCode(),
                headers: $exception->getHeaders(),
            );
        }

        return $this->responseFactory->fromStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Fachliche Ausnahmen ohne API-Abhängigkeit, die auch aus Warenkorb und Bestellung kommen.
     */
    private function domaenenProblem(\Throwable $exception): ?Response
    {
        return $this->customerProblemMapper->antwort($exception) ?? match (true) {
            $exception instanceof WareGesperrt => $this->responseFactory->fromProblemType(
                problemType: ProblemType::WareGesperrt,
                extensions: ['detail' => $exception->getMessage()],
            ),
            $exception instanceof WareVerkauft => $this->responseFactory->fromProblemType(ProblemType::WareVerkauft),
            default => null,
        };
    }

    /**
     * MapRequestPayload verpackt die ValidationFailedException als previous einer HttpException.
     */
    private function findValidationFailure(\Throwable $exception): ?ValidationFailedException
    {
        if ($exception instanceof ValidationFailedException) {
            return $exception;
        }

        $previous = $exception->getPrevious();
        if ($exception instanceof HttpExceptionInterface && $previous instanceof ValidationFailedException) {
            return $previous;
        }

        return null;
    }
}
