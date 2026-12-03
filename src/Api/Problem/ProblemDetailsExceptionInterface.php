<?php

declare(strict_types=1);

namespace App\Api\Problem;

/** Domain exception that is answered as Problem Details with its own `type`. */
interface ProblemDetailsExceptionInterface extends \Throwable
{
    public function getProblemType(): ProblemType;
}
