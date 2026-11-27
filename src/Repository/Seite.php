<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Eine Seite eines Abfrageergebnisses samt Gesamtzahl.
 *
 * @template T of object
 */
final readonly class Seite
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
    public static function ausAbfrage(
        QueryBuilder $abfrage,
        int $page,
        int $limit,
        bool $fetchJoinCollection = false,
    ): self {
        $abfrage->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);
        $paginator = new Paginator($abfrage, $fetchJoinCollection);

        return new self(iterator_to_array($paginator->getIterator(), false), $paginator->count());
    }
}
