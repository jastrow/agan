<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/**
 * Der Datentyp einer Eigenschaft mit vorhandenen Eigenschaftswerten ist nicht änderbar.
 */
final class EigenschaftDatentypGesperrt extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::EigenschaftDatentypGesperrt->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::EigenschaftDatentypGesperrt;
    }
}
