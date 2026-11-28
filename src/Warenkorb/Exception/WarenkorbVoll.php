<?php

declare(strict_types=1);

namespace App\Warenkorb\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/**
 * Der Warenkorb enthält bereits die maximale Anzahl an Positionen.
 */
final class WarenkorbVoll extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::WarenkorbVoll->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::WarenkorbVoll;
    }
}
