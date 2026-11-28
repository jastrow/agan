<?php

declare(strict_types=1);

namespace App\Repository;

use App\Bestellung\Bestellstatus;
use App\Entity\Bestellung;
use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Bestellung>
 */
final class BestellungRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bestellung::class);
    }

    /** Laufende Bestellung (`in_bestellung`) des Customers; je Customer höchstens eine. */
    public function findLaufendeFuerCustomer(Customer $customer): ?Bestellung
    {
        return $this->laufendeAbfrage($customer)->getQuery()->getOneOrNullResult();
    }

    public function findLaufendeIdFuerCustomer(Customer $customer): ?Uuid
    {
        $id = $this->laufendeAbfrage($customer)->select('b.id')->getQuery()->getOneOrNullResult();

        return $id === null ? null : $id['id'];
    }

    public function findMitPositionenUndWaren(Uuid $id): ?Bestellung
    {
        return $this->createQueryBuilder('b')
            ->addSelect('p', 'w', 'v', 'm', 'h', 'f')
            ->leftJoin('b.positionen', 'p')
            ->leftJoin('p.ware', 'w')
            ->leftJoin('w.version', 'v')
            ->leftJoin('v.modell', 'm')
            ->leftJoin('m.hersteller', 'h')
            ->leftJoin('w.farbe', 'f')
            ->andWhere('b.id = :id')
            ->setParameter('id', $id, UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function laufendeAbfrage(Customer $customer): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.customer = :customer')
            ->andWhere('b.status = :status')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->setParameter('status', Bestellstatus::InBestellung)
            ->setMaxResults(1);
    }
}
