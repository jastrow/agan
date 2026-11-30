<?php

declare(strict_types=1);

namespace App\Bestellung\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/** Parallele Änderung (veraltete Revision, Deadlock): nichts wurde gesperrt, der Start kann wiederholt werden. */
final class BestellungKonflikt extends \RuntimeException implements ProblemDetailsExceptionInterface
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(message: ProblemType::BestellungKonflikt->title(), previous: $previous);
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::BestellungKonflikt;
    }
}
