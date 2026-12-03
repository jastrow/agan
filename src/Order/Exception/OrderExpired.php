<?php

declare(strict_types=1);

namespace App\Order\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

final class OrderExpired extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::OrderExpired->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::OrderExpired;
    }
}
