<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/**
 * Eine verkaufte Ware ist weder änderbar noch löschbar.
 */
final class WareVerkauft extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::WareVerkauft->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::WareVerkauft;
    }
}
