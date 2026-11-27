<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ware;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Ware>
 */
final class WareRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ware::class);
    }

    /**
     * @return Seite<Ware>
     */
    public function findeSeite(int $page, int $limit, bool $geloescht, ?bool $verkauft): Seite
    {
        $abfrage = $this->detailAbfrage()
            ->andWhere($geloescht ? 'w.geloeschtAm IS NOT NULL' : 'w.geloeschtAm IS NULL')
            ->orderBy('w.eingestelltAm', 'DESC')
            ->addOrderBy('w.id', 'DESC');

        if ($verkauft !== null) {
            $abfrage->andWhere('w.verkauft = :verkauft')->setParameter('verkauft', $verkauft);
        }

        /** @var Seite<Ware> */
        return Seite::ausAbfrage($abfrage, $page, $limit, fetchJoinCollection: true);
    }

    /** Auch gelöschte Waren. */
    public function findMitDetails(Uuid $id): ?Ware
    {
        return $this->detailAbfrage()
            ->andWhere('w.id = :id')
            ->setParameter('id', $id, UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findAktivMitDetails(Uuid $id): ?Ware
    {
        return $this->detailAbfrage()
            ->andWhere('w.id = :id')
            ->andWhere('w.geloeschtAm IS NULL')
            ->setParameter('id', $id, UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function detailAbfrage(): QueryBuilder
    {
        return $this->createQueryBuilder('w')
            ->addSelect('v', 'm', 'h', 't', 'f', 'ew', 'e')
            ->join('w.version', 'v')
            ->join('v.modell', 'm')
            ->join('m.hersteller', 'h')
            ->join('m.warentyp', 't')
            ->join('w.farbe', 'f')
            ->leftJoin('w.eigenschaftswerte', 'ew')
            ->leftJoin('ew.eigenschaft', 'e');
    }
}
