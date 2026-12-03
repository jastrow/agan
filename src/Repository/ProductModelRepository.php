<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProductModel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<ProductModel>
 *
 * @implements ActiveFindable<ProductModel>
 */
final class ProductModelRepository extends ServiceEntityRepository implements ActiveFindable
{
    /** @use MasterDataQueryTrait<ProductModel> */
    use MasterDataQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ProductModel::class);
    }

    protected function listQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('h', 'w')
            ->innerJoin(join: 'e.manufacturer', alias: 'h')
            ->innerJoin(join: 'e.productType', alias: 'w');
    }

    /**
     * Active models for the catalog; filters combine with AND, deleted references exclude nothing.
     *
     * @return ResultPage<ProductModel>
     */
    public function findCatalogPage(int $page, int $limit, ?Uuid $manufacturer, ?Uuid $productType): ResultPage
    {
        $query = $this->sortedQuery(false);

        if ($manufacturer !== null) {
            $query->andWhere('h.id = :manufacturer')->setParameter(
                key: 'manufacturer',
                value: $manufacturer,
                type: UuidType::NAME,
            );
        }
        if ($productType !== null) {
            $query->andWhere('w.id = :productType')->setParameter(
                key: 'productType',
                value: $productType,
                type: UuidType::NAME,
            );
        }

        /** @var ResultPage<ProductModel> */
        return ResultPage::fromQuery(query: $query, page: $page, limit: $limit);
    }
}
