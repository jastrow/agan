<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * A page of a query result including the total count.
 *
 * @template T of object
 */
final readonly class ResultPage
{
    /**
     * @param list<T> $items
     */
    public function __construct(public array $items, public int $total)
    {
    }

    /**
     * @return self<object>
     */
    public static function fromQuery(
        QueryBuilder $query,
        int $page,
        int $limit,
        bool $fetchJoinCollection = false,
    ): self {
        $query->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);
        $paginator = new Paginator(query: $query, fetchJoinCollection: $fetchJoinCollection);

        return new self(
            items: iterator_to_array(iterator: $paginator->getIterator(), preserve_keys: false),
            total: $paginator->count(),
        );
    }
}
