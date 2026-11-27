<?php

declare(strict_types=1);

namespace App\Api\V1\Response;

final readonly class SeitenResponse
{
    /**
     * @param list<object> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $limit,
        public int $total,
    ) {
    }
}
