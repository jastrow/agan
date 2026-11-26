<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Eigenschaft;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Eigenschaft>
 */
final class EigenschaftRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Eigenschaft::class);
    }
}
