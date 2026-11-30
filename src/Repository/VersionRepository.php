<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Version;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Version>
 *
 * @implements AktivFindbar<Version>
 */
final class VersionRepository extends ServiceEntityRepository implements AktivFindbar
{
    /** @use StammdatenAbfrageTrait<Version> */
    use StammdatenAbfrageTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Version::class);
    }

    protected function listenAbfrage(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('m')
            ->innerJoin(join: 'e.modell', alias: 'm');
    }

    /**
     * Aktive Versionen für den Katalog; ein gelöschtes Modell schließt nichts aus.
     *
     * @return Seite<Version>
     */
    public function findeKatalogSeite(int $page, int $limit, ?Uuid $modell): Seite
    {
        $abfrage = $this->sortierteAbfrage(false);

        if ($modell !== null) {
            $abfrage->andWhere('m.id = :modell')->setParameter(key: 'modell', value: $modell, type: UuidType::NAME);
        }

        /** @var Seite<Version> */
        return Seite::ausAbfrage(abfrage: $abfrage, page: $page, limit: $limit);
    }

    /**
     * Alle aktiven Versionen mit aktivem Modell, Hersteller und Warentyp für Auswahllisten, ohne N+1.
     *
     * @return list<Version>
     */
    public function findeAuswahl(): array
    {
        /** @var list<Version> */
        return $this->createQueryBuilder('e')
            ->addSelect('m', 'h', 't')
            ->innerJoin(join: 'e.modell', alias: 'm')
            ->innerJoin(join: 'm.hersteller', alias: 'h')
            ->innerJoin(join: 'm.warentyp', alias: 't')
            ->andWhere('e.geloeschtAm IS NULL')
            ->andWhere('m.geloeschtAm IS NULL')
            ->andWhere('h.geloeschtAm IS NULL')
            ->andWhere('t.geloeschtAm IS NULL')
            ->orderBy(sort: 'h.name', order: 'ASC')
            ->addOrderBy(sort: 'm.name', order: 'ASC')
            ->addOrderBy(sort: 'e.name', order: 'ASC')
            ->addOrderBy(sort: 'e.id', order: 'ASC')
            ->getQuery()
            ->getResult();
    }
}
