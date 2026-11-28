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
        parent::__construct($registry, Warenkorb::class);
    }

    /** Lesend, mit Positionen und Stammdaten der Waren; null, wenn noch kein Warenkorb existiert. */
    public function findFuerCustomer(Customer $customer): ?Warenkorb
    {
        return $this->createQueryBuilder('k')
            ->addSelect('p', 'w', 'v', 'm', 'h', 'f')
            ->leftJoin('k.positionen', 'p')
            ->leftJoin('p.ware', 'w')
            ->leftJoin('w.version', 'v')
            ->leftJoin('v.modell', 'm')
            ->leftJoin('m.hersteller', 'h')
            ->leftJoin('w.farbe', 'f')
            ->andWhere('k.customer = :customer')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Legt den Warenkorb bei Bedarf race-frei an und sperrt ihn (SELECT ... FOR UPDATE).
     * Muss innerhalb einer Transaktion aufgerufen werden.
     */
    public function findOderLegeAnGesperrt(Customer $customer): Warenkorb
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO warenkorb (id, customer_id, angelegt_am) VALUES (:id, :customer, :am) '
            . 'ON CONFLICT (customer_id) DO NOTHING',
            [
                'id' => Uuid::v7()->toRfc4122(),
                'customer' => $customer->getId()->toRfc4122(),
                'am' => $this->clock->now()->format('Y-m-d H:i:s'),
            ],
        );

        $warenkorb = $this->getEntityManager()
            ->createQuery('SELECT k FROM ' . Warenkorb::class . ' k WHERE k.customer = :customer')
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
        \assert($warenkorb instanceof Warenkorb);

        return $warenkorb;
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
            ->setParameter('customer', $customer->getId(), UuidType::NAME)
            ->execute();
        return $anzahl;
    }
}
