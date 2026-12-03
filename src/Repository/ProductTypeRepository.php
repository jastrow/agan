<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProductType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProductType>
 *
 * @implements ActiveFindable<ProductType>
 */
final class ProductTypeRepository extends ServiceEntityRepository implements ActiveFindable
{
    /** @use MasterDataQueryTrait<ProductType> */
    use MasterDataQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ProductType::class);
    }
}
