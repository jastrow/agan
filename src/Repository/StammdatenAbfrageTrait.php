<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Stammdatum;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Gemeinsame Abfragen der Stammdaten-Repositories (Alias `e`).
 *
 * @template T of Stammdatum
 *
 * @phpstan-require-extends EntityRepository
 */
trait StammdatenAbfrageTrait
{
    /**
     * @return T|null
     */
    public function findAktiv(Uuid $id): ?object
    {
        /** @var T|null */
        return $this->listenAbfrage()
            ->andWhere('e.geloeschtAm IS NULL')
            ->andWhere('e.id = :id')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Seite<T>
     */
    public function findeSeite(int $page, int $limit, bool $geloescht): Seite
    {
        /** @var Seite<T> */
        return Seite::ausAbfrage(abfrage: $this->sortierteAbfrage($geloescht), page: $page, limit: $limit);
    }

    /**
     * Alle nicht gelöschten Einträge, sortiert nach Name und Id (für Auswahllisten).
     *
     * @return list<T>
     */
    public function findeAlleAktiv(): array
    {
        /** @var list<T> */
        return $this->sortierteAbfrage(false)->getQuery()->getResult();
    }

    /**
     * Listenabfrage nach Löschstatus, sortiert nach Name und Id.
     */
    protected function sortierteAbfrage(bool $geloescht): QueryBuilder
    {
        return $this->listenAbfrage()
            ->andWhere($geloescht ? 'e.geloeschtAm IS NOT NULL' : 'e.geloeschtAm IS NULL')
            ->orderBy(sort: 'e.name', order: 'ASC')
            ->addOrderBy(sort: 'e.id', order: 'ASC');
    }

    /**
     * Überschreibbar für Fetch-Joins, damit Listen ohne N+1 laden.
     */
    protected function listenAbfrage(): QueryBuilder
    {
        return $this->createQueryBuilder('e');
    }
}
