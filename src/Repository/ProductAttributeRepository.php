<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProductAttribute;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProductAttribute>
 *
 * @implements ActiveFindable<ProductAttribute>
 */
final class ProductAttributeRepository extends ServiceEntityRepository implements ActiveFindable
{
    /** @use MasterDataQueryTrait<ProductAttribute> */
    use MasterDataQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ProductAttribute::class);
    }

    protected function listQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('w')
            ->innerJoin(join: 'e.productType', alias: 'w');
    }
}
