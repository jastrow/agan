<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Eigenschaft;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Eigenschaft>
 *
 * @implements AktivFindbar<Eigenschaft>
 */
final class EigenschaftRepository extends ServiceEntityRepository implements AktivFindbar
{
    /** @use StammdatenAbfrageTrait<Eigenschaft> */
    use StammdatenAbfrageTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Eigenschaft::class);
    }

    protected function listenAbfrage(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('w')
            ->innerJoin(join: 'e.warentyp', alias: 'w');
    }
}
