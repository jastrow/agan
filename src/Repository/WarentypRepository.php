<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Warentyp;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Warentyp>
 */
final class WarentypRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Warentyp::class);
    }
}
