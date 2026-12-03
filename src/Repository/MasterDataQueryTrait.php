<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MasterDataItem;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Shared queries of the master data repositories (alias `e`).
 *
 * @template T of MasterDataItem
 *
 * @phpstan-require-extends EntityRepository
 */
trait MasterDataQueryTrait
{
    /**
     * @return T|null
     */
    public function findActive(Uuid $id): ?object
    {
        /** @var T|null */
        return $this->listQuery()
            ->andWhere('e.deletedAt IS NULL')
            ->andWhere('e.id = :id')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return ResultPage<T>
     */
    public function findPage(int $page, int $limit, bool $deleted): ResultPage
    {
        /** @var ResultPage<T> */
        return ResultPage::fromQuery(query: $this->sortedQuery($deleted), page: $page, limit: $limit);
    }

    /**
     * All non-deleted entries, sorted by name and ID (for choice lists).
     *
     * @return list<T>
     */
    public function findAllActive(): array
    {
        /** @var list<T> */
        return $this->sortedQuery(false)->getQuery()->getResult();
    }

    /** List query by deletion status, sorted by name and ID. */
    protected function sortedQuery(bool $deleted): QueryBuilder
    {
        return $this->listQuery()
            ->andWhere($deleted ? 'e.deletedAt IS NOT NULL' : 'e.deletedAt IS NULL')
            ->orderBy(sort: 'e.name', order: 'ASC')
            ->addOrderBy(sort: 'e.id', order: 'ASC');
    }

    /** Overridable for fetch joins so that lists load without N+1. */
    protected function listQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('e');
    }
}
