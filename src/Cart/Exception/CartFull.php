<?php

declare(strict_types=1);

namespace App\Cart\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/** The cart already contains the maximum number of items. */
final class CartFull extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::CartFull->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::CartFull;
    }
}
