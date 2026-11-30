<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Farbe;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Farbe>
 *
 * @implements AktivFindbar<Farbe>
 */
final class FarbeRepository extends ServiceEntityRepository implements AktivFindbar
{
    /** @use StammdatenAbfrageTrait<Farbe> */
    use StammdatenAbfrageTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Farbe::class);
    }
}
