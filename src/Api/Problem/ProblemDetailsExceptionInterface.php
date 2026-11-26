<?php

declare(strict_types=1);

namespace App\Api\Problem;

/**
 * Fachliche Exception, die als Problem Details mit eigenem `type` beantwortet wird.
 */
interface ProblemDetailsExceptionInterface extends \Throwable
{
    public function getProblemType(): ProblemType;
}
