<?php

declare(strict_types=1);

namespace App\Order\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/** Parallel change (stale revision, deadlock): nothing was reserved, the start can be repeated. */
final class OrderConflict extends \RuntimeException implements ProblemDetailsExceptionInterface
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(message: ProblemType::OrderConflict->title(), previous: $previous);
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::OrderConflict;
    }
}
