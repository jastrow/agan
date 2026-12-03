<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProductAttribute;
use App\Entity\ProductAttributeValue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProductAttributeValue>
 */
final class ProductAttributeValueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ProductAttributeValue::class);
    }

    /** Counts all values of the attribute, including those of deleted articles. */
    public function existsFor(ProductAttribute $productAttribute): bool
    {
        return $this->count(['productAttribute' => $productAttribute]) > 0;
    }
}
