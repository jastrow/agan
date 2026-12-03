<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Color;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Color>
 *
 * @implements ActiveFindable<Color>
 */
final class ColorRepository extends ServiceEntityRepository implements ActiveFindable
{
    /** @use MasterDataQueryTrait<Color> */
    use MasterDataQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Color::class);
    }
}
