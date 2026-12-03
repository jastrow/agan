<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Manufacturer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Manufacturer>
 *
 * @implements ActiveFindable<Manufacturer>
 */
final class ManufacturerRepository extends ServiceEntityRepository implements ActiveFindable
{
    /** @use MasterDataQueryTrait<Manufacturer> */
    use MasterDataQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Manufacturer::class);
    }
}
