<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Modell;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Modell>
 *
 * @implements AktivFindbar<Modell>
 */
final class ModellRepository extends ServiceEntityRepository implements AktivFindbar
{
    /** @use StammdatenAbfrageTrait<Modell> */
    use StammdatenAbfrageTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Modell::class);
    }

    protected function listenAbfrage(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('h', 'w')
            ->innerJoin(join: 'e.hersteller', alias: 'h')
            ->innerJoin(join: 'e.warentyp', alias: 'w');
    }

    /**
     * Aktive Modelle für den Katalog; Filter wirken als UND, gelöschte Referenzen schließen nichts aus.
     *
     * @return Seite<Modell>
     */
    public function findeKatalogSeite(int $page, int $limit, ?Uuid $hersteller, ?Uuid $warentyp): Seite
    {
        $abfrage = $this->sortierteAbfrage(false);

        if ($hersteller !== null) {
            $abfrage->andWhere('h.id = :hersteller')->setParameter(
                key: 'hersteller',
                value: $hersteller,
                type: UuidType::NAME,
            );
        }
        if ($warentyp !== null) {
            $abfrage->andWhere('w.id = :warentyp')->setParameter(
                key: 'warentyp',
                value: $warentyp,
                type: UuidType::NAME,
            );
        }

        /** @var Seite<Modell> */
        return Seite::ausAbfrage(abfrage: $abfrage, page: $page, limit: $limit);
    }
}
