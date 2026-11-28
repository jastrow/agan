<?php

declare(strict_types=1);

namespace App\Bestellung\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

final class WarenkorbLeer extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::WarenkorbLeer->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::WarenkorbLeer;
    }
}
