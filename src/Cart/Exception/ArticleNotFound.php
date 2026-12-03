<?php

declare(strict_types=1);

namespace App\Cart\Exception;

use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemType;

/** The article does not exist or is deleted. */
final class ArticleNotFound extends \DomainException implements ProblemDetailsExceptionInterface
{
    public function __construct()
    {
        parent::__construct(ProblemType::ArticleNotFound->title());
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::ArticleNotFound;
    }
}
