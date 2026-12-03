<?php

declare(strict_types=1);

namespace App\Api\Problem;

/** Domain exception that adds extra fields (RFC 9457, extension members) to the response. */
interface ProblemDetailsExtensionInterface extends ProblemDetailsExceptionInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getProblemExtensions(): array;
}
