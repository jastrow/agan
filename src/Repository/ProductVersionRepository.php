<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProductVersion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<ProductVersion>
 *
 * @implements ActiveFindable<ProductVersion>
 */
final class ProductVersionRepository extends ServiceEntityRepository implements ActiveFindable
{
    /** @use MasterDataQueryTrait<ProductVersion> */
    use MasterDataQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ProductVersion::class);
    }

    protected function listQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('m')
            ->innerJoin(join: 'e.productModel', alias: 'm');
    }

    /**
     * Active versions for the catalog; a deleted model excludes nothing.
     *
     * @return ResultPage<ProductVersion>
     */
    public function findCatalogPage(int $page, int $limit, ?Uuid $productModel): ResultPage
    {
        $query = $this->sortedQuery(false);

        if ($productModel !== null) {
            $query->andWhere('m.id = :productModel')->setParameter(
                key: 'productModel',
                value: $productModel,
                type: UuidType::NAME,
            );
        }

        /** @var ResultPage<ProductVersion> */
        return ResultPage::fromQuery(query: $query, page: $page, limit: $limit);
    }

    /**
     * All active versions with active model, manufacturer and product type for choice lists, without N+1.
     *
     * @return list<ProductVersion>
     */
    public function findOptions(): array
    {
        /** @var list<ProductVersion> */
        return $this->createQueryBuilder('e')
            ->addSelect('m', 'h', 't')
            ->innerJoin(join: 'e.productModel', alias: 'm')
            ->innerJoin(join: 'm.manufacturer', alias: 'h')
            ->innerJoin(join: 'm.productType', alias: 't')
            ->andWhere('e.deletedAt IS NULL')
            ->andWhere('m.deletedAt IS NULL')
            ->andWhere('h.deletedAt IS NULL')
            ->andWhere('t.deletedAt IS NULL')
            ->orderBy(sort: 'h.name', order: 'ASC')
            ->addOrderBy(sort: 'm.name', order: 'ASC')
            ->addOrderBy(sort: 'e.name', order: 'ASC')
            ->addOrderBy(sort: 'e.id', order: 'ASC')
            ->getQuery()
            ->getResult();
    }
}
