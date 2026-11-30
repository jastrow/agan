<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Warentyp;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Warentyp>
 *
 * @implements AktivFindbar<Warentyp>
 */
final class WarentypRepository extends ServiceEntityRepository implements AktivFindbar
{
    /** @use StammdatenAbfrageTrait<Warentyp> */
    use StammdatenAbfrageTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Warentyp::class);
    }
}
