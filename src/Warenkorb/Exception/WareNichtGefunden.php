<?php

declare(strict_types=1);

namespace App\Warenkorb\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/**
 * Die Ware existiert nicht oder ist gelöscht.
 */
final class WareNichtGefunden extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::WareNichtGefunden->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::WareNichtGefunden;
    }
}
