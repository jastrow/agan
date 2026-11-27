<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Modell;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Modell>
 *
 * @implements AktivFindbar<Modell>
 */
final class ModellRepository extends ServiceEntityRepository implements AktivFindbar
{
    /** @use StammdatenAbfrageTrait<Modell> */
    use StammdatenAbfrageTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Modell::class);
    }

    protected function listenAbfrage(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('h', 'w')
            ->innerJoin('e.hersteller', 'h')
            ->innerJoin('e.warentyp', 'w');
    }
}
