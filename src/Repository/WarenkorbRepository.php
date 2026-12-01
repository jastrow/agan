<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\Warenkorb;
use App\Entity\Warenkorbposition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Warenkorb>
 */
final class WarenkorbRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct(registry: $registry, entityClass: Warenkorb::class);
    }

    /** Lesend, mit Positionen und Stammdaten der Waren; null, wenn noch kein Warenkorb existiert. */
    public function findFuerCustomer(Customer $customer): ?Warenkorb
    {
        return $this->createQueryBuilder('k')
            ->addSelect('p', 'w', 'v', 'm', 'h', 'f')
            ->leftJoin(join: 'k.positionen', alias: 'p')
            ->leftJoin(join: 'p.ware', alias: 'w')
            ->leftJoin(join: 'w.version', alias: 'v')
            ->leftJoin(join: 'v.modell', alias: 'm')
            ->leftJoin(join: 'm.hersteller', alias: 'h')
            ->leftJoin(join: 'w.farbe', alias: 'f')
            ->andWhere('k.customer = :customer')
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Legt den Warenkorb race-frei an, falls er fehlt (INSERT ... ON CONFLICT DO NOTHING).
     *
     * @return bool true, wenn der Warenkorb neu angelegt wurde
     */
    public function legeAnFallsFehlt(Customer $customer): bool
    {
        $angelegt = $this->getEntityManager()->getConnection()->executeStatement(
            sql: 'INSERT INTO warenkorb (id, customer_id, angelegt_am) VALUES (:id, :customer, :am) '
            . 'ON CONFLICT (customer_id) DO NOTHING',
            params: [
                'id' => Uuid::v7()->toRfc4122(),
                'customer' => $customer->getId()->toRfc4122(),
                'am' => $this->clock->now()->format('Y-m-d H:i:s'),
            ],
        );

        return $angelegt === 1;
    }

    public function gehoertCustomer(Uuid $warenkorbId, Customer $customer): bool
    {
        $anzahl = $this->getEntityManager()
            ->createQuery(
                'SELECT COUNT(k.id) FROM ' . Warenkorb::class . ' k WHERE k.id = :id AND k.customer = :customer',
            )
            ->setParameter(key: 'id', value: $warenkorbId, type: UuidType::NAME)
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->getSingleScalarResult();

        return (int) $anzahl > 0;
    }

    /**
     * Legt den Warenkorb bei Bedarf race-frei an und sperrt ihn (SELECT ... FOR UPDATE).
     * Muss innerhalb einer Transaktion aufgerufen werden.
     */
    public function findOderLegeAnGesperrt(Customer $customer): Warenkorb
    {
        $this->legeAnFallsFehlt($customer);

        $warenkorb = $this->getEntityManager()
            ->createQuery('SELECT k FROM ' . Warenkorb::class . ' k WHERE k.customer = :customer')
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
        \assert($warenkorb instanceof Warenkorb);

        return $warenkorb;
    }

    /**
     * Liest Ware-ID und Preis-Snapshot der Positionen direkt aus der Datenbank (Skalar-Abfrage, nie aus dem
     * Identity Map). Zusammen mit `findOderLegeAnGesperrt()` in derselben Transaktion aufrufen.
     *
     * @return list<array{wareId: Uuid, preisSnapshot: int}>
     */
    public function findPositionenAktuell(Warenkorb $warenkorb): array
    {
        /** @var list<array{wareId: string, preisSnapshot: int}> $zeilen */
        $zeilen = $this->getEntityManager()
            ->createQuery(
                'SELECT IDENTITY(p.ware) AS wareId, p.preisSnapshot AS preisSnapshot FROM '
                . Warenkorbposition::class . ' p WHERE p.warenkorb = :warenkorb ORDER BY p.hinzugefuegtAm, p.id',
            )
            ->setParameter(key: 'warenkorb', value: $warenkorb->getId(), type: UuidType::NAME)
            ->getArrayResult();

        return array_map(
            callback: static fn (array $zeile): array => [
                'wareId' => Uuid::fromString($zeile['wareId']),
                'preisSnapshot' => $zeile['preisSnapshot'],
            ],
            array: $zeilen,
        );
    }

    /** Anzahl der Positionen des Customers (COUNT, legt nichts an, lädt keinen Warenkorb). */
    public function zaehleFuerCustomer(Customer $customer): int
    {
        return (int) $this->getEntityManager()
            ->createQuery(
                'SELECT COUNT(p.id) FROM ' . Warenkorbposition::class . ' p WHERE p.warenkorb IN '
                . '(SELECT k.id FROM ' . Warenkorb::class . ' k WHERE k.customer = :customer)',
            )
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->getSingleScalarResult();
    }

    /** Löscht alle Positionen; die Warenkorb-Zeile bleibt bestehen. */
    public function leereFuerCustomer(Customer $customer): int
    {
        /** @var int $anzahl */
        $anzahl = $this->getEntityManager()
            ->createQuery(
                'DELETE FROM ' . Warenkorbposition::class . ' p WHERE p.warenkorb IN '
                . '(SELECT k.id FROM ' . Warenkorb::class . ' k WHERE k.customer = :customer)',
            )
            ->setParameter(key: 'customer', value: $customer->getId(), type: UuidType::NAME)
            ->execute();
        return $anzahl;
    }
}
