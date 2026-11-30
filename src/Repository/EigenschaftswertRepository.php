<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Eigenschaft;
use App\Entity\Eigenschaftswert;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Eigenschaftswert>
 */
final class EigenschaftswertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Eigenschaftswert::class);
    }

    /**
     * Zählt alle Werte der Eigenschaft, auch die von gelöschten Waren.
     */
    public function existiertFuer(Eigenschaft $eigenschaft): bool
    {
        return $this->count(['eigenschaft' => $eigenschaft]) > 0;
    }
}
