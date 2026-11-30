<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Hersteller;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Hersteller>
 *
 * @implements AktivFindbar<Hersteller>
 */
final class HerstellerRepository extends ServiceEntityRepository implements AktivFindbar
{
    /** @use StammdatenAbfrageTrait<Hersteller> */
    use StammdatenAbfrageTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Hersteller::class);
    }
}
