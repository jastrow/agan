<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/** The data type of a product attribute with existing attribute values cannot be changed. */
final class ProductAttributeDataTypeLocked extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::ProductAttributeDataTypeLocked->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::ProductAttributeDataTypeLocked;
    }
}
