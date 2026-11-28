<?php

declare(strict_types=1);

namespace App\Api\Problem;

/**
 * Fachliche Exception, die zusätzliche Felder (RFC 9457, Extension Members) in die Antwort aufnimmt.
 */
interface ProblemDetailsErweiterungInterface extends ProblemDetailsExceptionInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getProblemErweiterungen(): array;
}
