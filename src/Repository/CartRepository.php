<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Cart;
use App\Entity\CartItem;
use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Cart>
 */
final class CartRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct(registry: $registry, entityClass: Cart::class);
    }

    /** Read-only, with items and master data of the articles; null if no cart exists yet. */
    public function findForCustomer(Customer $customer): ?Cart
    {
        return $this->createQueryBuilder('k')
            ->addSelect('p', 'w', 'v', 'm', 'h', 'f')
            ->leftJoin(join: 'k.items', alias: 'p')
            ->leftJoin(join: 'p.article', alias: 'w')
            ->leftJoin(join: 'w.productVersion', alias: 'v')
            ->leftJoin(join: 'v.productModel', alias: 'm')
            ->leftJoin(join: 'm.manufacturer', alias: 'h')
            ->leftJoin(join: 'w.color', alias: 'f')
            ->andWhere('k.customer = :customer')
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Creates the cart race-free if it is missing (INSERT ... ON CONFLICT DO NOTHING).
     *
     * @return bool true if the cart was newly created
     */
    public function createIfMissing(Customer $customer): bool
    {
        $createdAt = $this->getEntityManager()->getConnection()->executeStatement(
            sql: 'INSERT INTO cart (id, customer_id, created_at) VALUES (:id, :customer, :am) '
            . 'ON CONFLICT (customer_id) DO NOTHING',
            params: [
                'id' => Uuid::v7()->toRfc4122(),
                'customer' => $customer->getId()->toRfc4122(),
                'am' => $this->clock->now()->format('Y-m-d H:i:s'),
            ],
        );

        return $createdAt === 1;
    }

    public function belongsToCustomer(Uuid $cartId, Customer $customer): bool
    {
        $count = $this->getEntityManager()
            ->createQuery(
                'SELECT COUNT(k.id) FROM ' . Cart::class . ' k WHERE k.id = :id AND k.customer = :customer',
            )
            ->setParameter(key: 'id', value: $cartId, type: UuidType::NAME)
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    /**
     * Creates the cart race-free if needed and locks it (SELECT ... FOR UPDATE).
     * Must be called within a transaction.
     */
    public function findOrCreateLocked(Customer $customer): Cart
    {
        $this->createIfMissing($customer);

        $cart = $this->getEntityManager()
            ->createQuery('SELECT k FROM ' . Cart::class . ' k WHERE k.customer = :customer')
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
        \assert($cart instanceof Cart);

        return $cart;
    }

    /**
     * Reads article ID and price snapshot of the items directly from the database (scalar query, never from the
     * identity map). Call together with `findOrCreateLocked()` in the same transaction.
     *
     * @return list<array{articleId: Uuid, priceSnapshot: int}>
     */
    public function findItemsWithCurrentData(Cart $cart): array
    {
        /** @var list<array{articleId: string, priceSnapshot: int}> $rows */
        $rows = $this->getEntityManager()
            ->createQuery(
                'SELECT IDENTITY(p.article) AS articleId, p.priceSnapshot AS priceSnapshot FROM '
                . CartItem::class . ' p WHERE p.cart = :cart ORDER BY p.addedAt, p.id',
            )
            ->setParameter(key: 'cart', value: $cart->getId(), type: UuidType::NAME)
            ->getArrayResult();

        return array_map(
            callback: static fn (array $row): array => [
                'articleId' => Uuid::fromString($row['articleId']),
                'priceSnapshot' => $row['priceSnapshot'],
            ],
            array: $rows,
        );
    }

    /** Number of items of the customer (COUNT, creates nothing, loads no cart). */
    public function countForCustomer(Customer $customer): int
    {
        return (int) $this->getEntityManager()
            ->createQuery(
                'SELECT COUNT(p.id) FROM ' . CartItem::class . ' p WHERE p.cart IN '
                . '(SELECT k.id FROM ' . Cart::class . ' k WHERE k.customer = :customer)',
            )
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->getSingleScalarResult();
    }

    /** Deletes all items; the cart row stays. */
    public function clearForCustomer(Customer $customer): int
    {
        /** @var int $count */
        $count = $this->getEntityManager()
            ->createQuery(
                'DELETE FROM ' . CartItem::class . ' p WHERE p.cart IN '
                . '(SELECT k.id FROM ' . Cart::class . ' k WHERE k.customer = :customer)',
            )
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->execute();
        return $count;
    }
}
