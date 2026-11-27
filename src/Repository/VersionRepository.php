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
        parent::__construct($registry, Version::class);
    }

    protected function listenAbfrage(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('m')
            ->innerJoin('e.modell', 'm');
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
            $abfrage->andWhere('m.id = :modell')->setParameter('modell', $modell, UuidType::NAME);
        }

        /** @var Seite<Version> */
        return Seite::ausAbfrage($abfrage, $page, $limit);
    }
}
