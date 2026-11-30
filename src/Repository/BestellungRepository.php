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
        parent::__construct(registry: $registry, entityClass: Bestellung::class);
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
            ->leftJoin(join: 'b.positionen', alias: 'p')
            ->leftJoin(join: 'p.ware', alias: 'w')
            ->leftJoin(join: 'w.version', alias: 'v')
            ->leftJoin(join: 'v.modell', alias: 'm')
            ->leftJoin(join: 'm.hersteller', alias: 'h')
            ->leftJoin(join: 'w.farbe', alias: 'f')
            ->andWhere('b.id = :id')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function laufendeAbfrage(Customer $customer): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.customer = :customer')
            ->andWhere('b.status = :status')
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->setParameter(key: 'status', value: Bestellstatus::InBestellung)
            ->setMaxResults(1);
    }
}
