<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\Order;
use App\Order\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Order>
 */
final class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Order::class);
    }

    /** Running order (`in_bestellung`) of the customer; at most one per customer. */
    public function findInProgressForCustomer(Customer $customer): ?Order
    {
        return $this->inProgressQuery($customer)->getQuery()->getOneOrNullResult();
    }

    public function findInProgressIdForCustomer(Customer $customer): ?Uuid
    {
        $id = $this->inProgressQuery($customer)->select('b.id')->getQuery()->getOneOrNullResult();

        return $id === null ? null : $id['id'];
    }

    public function findWithItemsAndArticles(Uuid $id): ?Order
    {
        return $this->createQueryBuilder('b')
            ->addSelect('p', 'w', 'v', 'm', 'h', 'f')
            ->leftJoin(join: 'b.items', alias: 'p')
            ->leftJoin(join: 'p.article', alias: 'w')
            ->leftJoin(join: 'w.productVersion', alias: 'v')
            ->leftJoin(join: 'v.productModel', alias: 'm')
            ->leftJoin(join: 'm.manufacturer', alias: 'h')
            ->leftJoin(join: 'w.color', alias: 'f')
            ->andWhere('b.id = :id')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function inProgressQuery(Customer $customer): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.customer = :customer')
            ->andWhere('b.status = :status')
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->setParameter(key: 'status', value: OrderStatus::InProgress)
            ->setMaxResults(1);
    }
}
