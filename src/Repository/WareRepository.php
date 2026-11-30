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
        parent::__construct(registry: $registry, entityClass: Ware::class);
    }

    /**
     * @return Seite<Ware>
     */
    public function findeSeite(int $page, int $limit, bool $geloescht, ?bool $verkauft): Seite
    {
        $abfrage = $this->detailAbfrage()
            ->andWhere($geloescht ? 'w.geloeschtAm IS NOT NULL' : 'w.geloeschtAm IS NULL')
            ->orderBy(sort: 'w.eingestelltAm', order: 'DESC')
            ->addOrderBy(sort: 'w.id', order: 'DESC');

        if ($verkauft !== null) {
            $abfrage->andWhere('w.verkauft = :verkauft')->setParameter(key: 'verkauft', value: $verkauft);
        }

        /** @var Seite<Ware> */
        return Seite::ausAbfrage(abfrage: $abfrage, page: $page, limit: $limit, fetchJoinCollection: true);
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
                $parameter = 'f_' . str_replace(search: '.', replace: '_', subject: $feld);
                $abfrage->andWhere($feld . ' = :' . $parameter)->setParameter(
                    key: $parameter,
                    value: $id,
                    type: UuidType::NAME,
                );
            }
        }

        match ($sortierung) {
            WarenSortierung::EingestelltAmDesc => $abfrage
                ->orderBy(sort: 'w.eingestelltAm', order: 'DESC')
                ->addOrderBy(sort: 'w.id', order: 'DESC'),
            WarenSortierung::PreisAsc => $abfrage->orderBy(
                sort: 'w.preis',
                order: 'ASC',
            )->addOrderBy(sort: 'w.id', order: 'ASC'),
            WarenSortierung::PreisDesc => $abfrage->orderBy(
                sort: 'w.preis',
                order: 'DESC',
            )->addOrderBy(sort: 'w.id', order: 'DESC'),
        };

        /** @var Seite<Ware> */
        return Seite::ausAbfrage(abfrage: $abfrage, page: $page, limit: $limit, fetchJoinCollection: true);
    }

    /** Auch gelöschte Waren. */
    public function findMitDetails(Uuid $id): ?Ware
    {
        return $this->detailAbfrage()
            ->andWhere('w.id = :id')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findAktivMitDetails(Uuid $id): ?Ware
    {
        return $this->detailAbfrage()
            ->andWhere('w.id = :id')
            ->andWhere('w.geloeschtAm IS NULL')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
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
            ->join(join: 'w.version', alias: 'v')
            ->join(join: 'v.modell', alias: 'm')
            ->join(join: 'm.hersteller', alias: 'h')
            ->join(join: 'w.farbe', alias: 'f')
            ->andWhere('w.id IN (:ids)')
            ->setParameter(
                key: 'ids',
                value: array_map(callback: static fn (Uuid $id): string => $id->toRfc4122(), array: $ids),
                type: ArrayParameterType::STRING,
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
            ->join(join: 'w.version', alias: 'v')
            ->join(join: 'v.modell', alias: 'm')
            ->join(join: 'm.hersteller', alias: 'h')
            ->join(join: 'm.warentyp', alias: 't')
            ->join(join: 'w.farbe', alias: 'f')
            ->leftJoin(join: 'w.eigenschaftswerte', alias: 'ew')
            ->leftJoin(join: 'ew.eigenschaft', alias: 'e');
    }
}
