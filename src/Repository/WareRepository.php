<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ware;
use App\Ware\WarenSortierung;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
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

    /**
     * Öffentlicher Katalog: nicht verkauft, nicht gelöscht; Stammdaten unabhängig von ihrem Löschstatus.
     *
     * @return Seite<Ware>
     */
    public function findeKatalogSeite(
        int $page,
        int $limit,
        WarenSortierung $sortierung,
        ?Uuid $warentyp = null,
        ?Uuid $hersteller = null,
        ?Uuid $modell = null,
        ?Uuid $version = null,
    ): Seite {
        $abfrage = $this->detailAbfrage()
            ->andWhere('w.geloeschtAm IS NULL')
            ->andWhere('w.verkauft = false');

        foreach (['t.id' => $warentyp, 'h.id' => $hersteller, 'm.id' => $modell, 'v.id' => $version] as $feld => $id) {
            if ($id !== null) {
                $parameter = 'f_' . str_replace('.', '_', $feld);
                $abfrage->andWhere($feld . ' = :' . $parameter)->setParameter($parameter, $id, UuidType::NAME);
            }
        }

        match ($sortierung) {
            WarenSortierung::EingestelltAmDesc => $abfrage
                ->orderBy('w.eingestelltAm', 'DESC')
                ->addOrderBy('w.id', 'DESC'),
            WarenSortierung::PreisAsc => $abfrage->orderBy('w.preis', 'ASC')->addOrderBy('w.id', 'ASC'),
            WarenSortierung::PreisDesc => $abfrage->orderBy('w.preis', 'DESC')->addOrderBy('w.id', 'DESC'),
        };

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

    /**
     * Eine Abfrage, auch gelöschte und verkaufte Waren.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, Ware> indiziert nach Id (RFC 4122)
     */
    public function findNachIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Ware> $waren */
        $waren = $this->createQueryBuilder('w')
            ->addSelect('v', 'm', 'h', 'f')
            ->join('w.version', 'v')
            ->join('v.modell', 'm')
            ->join('m.hersteller', 'h')
            ->join('w.farbe', 'f')
            ->andWhere('w.id IN (:ids)')
            ->setParameter(
                'ids',
                array_map(static fn (Uuid $id): string => $id->toRfc4122(), $ids),
                ArrayParameterType::STRING,
            )
            ->getQuery()
            ->getResult();

        $nachId = [];
        foreach ($waren as $ware) {
            $nachId[$ware->getId()->toRfc4122()] = $ware;
        }

        return $nachId;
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
