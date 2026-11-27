<?php

declare(strict_types=1);

namespace App\Api\V1\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PaginationQuery
{
    public const int DEFAULT_LIMIT = 20;
    public const int MAX_LIMIT = 100;

    public function __construct(
        #[Assert\Positive(message: 'Die Seite muss mindestens 1 sein.')]
        public int $page = 1,
        #[Assert\Range(
            min: 1,
            max: self::MAX_LIMIT,
            notInRangeMessage: 'Das Limit muss zwischen {{ min }} und {{ max }} liegen.',
        )]
        public int $limit = self::DEFAULT_LIMIT,
    ) {
    }
}
