<?php

declare(strict_types=1);

namespace App\Api\Problem;

use App\Article\ArticleReserved;
use App\Article\ArticleSold;
use App\Article\MasterDataDeleted;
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
 * Converts every exception under /api into Problem Details.
 *
 * Priority -64: after the logging of the ErrorListener (0), before its HTML/JSON error page (-128).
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
        $domainProblem = $this->domainProblem($exception);
        if ($domainProblem !== null) {
            return $domainProblem;
        }

        if ($exception instanceof ProblemDetailsExtensionInterface) {
            return $this->responseFactory->fromProblemType(
                problemType: $exception->getProblemType(),
                extensions: $exception->getProblemExtensions(),
            );
        }

        if ($exception instanceof ProblemDetailsExceptionInterface) {
            return $this->responseFactory->fromProblemType($exception->getProblemType());
        }

        if ($exception instanceof OptimisticLockException) {
            return $this->responseFactory->fromProblemType(ProblemType::RevisionConflict);
        }

        // Only happens with parallel requests after UniqueEntity passed (TOCTOU).
        if ($exception instanceof UniqueConstraintViolationException) {
            return $this->responseFactory->fromProblemType(ProblemType::ConcurrentModification);
        }

        if ($exception instanceof MasterDataDeleted) {
            return $this->responseFactory->fromViolations($exception->violations());
        }

        $validationFailed = $this->findValidationFailure($exception);
        if ($validationFailed !== null) {
            return $this->responseFactory->fromViolations(
                violations: $validationFailed->getViolations(),
                payload: $validationFailed->getValue(),
            );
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

    /** Domain exceptions without API dependency that also come from cart and order. */
    private function domainProblem(\Throwable $exception): ?Response
    {
        return $this->customerProblemMapper->toResponse($exception) ?? match (true) {
            $exception instanceof ArticleReserved => $this->responseFactory->fromProblemType(
                problemType: ProblemType::ArticleReserved,
                extensions: ['detail' => $exception->getMessage()],
            ),
            $exception instanceof ArticleSold => $this->responseFactory->fromProblemType(ProblemType::ArticleSold),
            default => null,
        };
    }

    /** MapRequestPayload wraps the ValidationFailedException as previous of an HttpException. */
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
