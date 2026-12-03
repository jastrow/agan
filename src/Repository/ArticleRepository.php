<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\ArticleSorting;
use App\Entity\Article;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Article>
 */
final class ArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Article::class);
    }

    /**
     * @return ResultPage<Article>
     */
    public function findPage(int $page, int $limit, bool $deleted, ?bool $sold): ResultPage
    {
        $query = $this->detailQuery()
            ->andWhere($deleted ? 'w.deletedAt IS NOT NULL' : 'w.deletedAt IS NULL')
            ->orderBy(sort: 'w.listedAt', order: 'DESC')
            ->addOrderBy(sort: 'w.id', order: 'DESC');

        if ($sold !== null) {
            $query->andWhere('w.sold = :sold')->setParameter(key: 'sold', value: $sold);
        }

        /** @var ResultPage<Article> */
        return ResultPage::fromQuery(query: $query, page: $page, limit: $limit, fetchJoinCollection: true);
    }

    /**
     * Public catalog: not sold, not deleted; master data regardless of its deletion status.
     *
     * @return ResultPage<Article>
     */
    public function findCatalogPage(
        int $page,
        int $limit,
        ArticleSorting $sorting,
        ?Uuid $productType = null,
        ?Uuid $manufacturer = null,
        ?Uuid $productModel = null,
        ?Uuid $productVersion = null,
    ): ResultPage {
        $query = $this->detailQuery()
            ->andWhere('w.deletedAt IS NULL')
            ->andWhere('w.sold = false');

        foreach (
            [
            't.id' => $productType,
            'h.id' => $manufacturer,
            'm.id' => $productModel,
            'v.id' => $productVersion,
            ] as $field => $id
        ) {
            if ($id !== null) {
                $parameter = 'f_' . str_replace(search: '.', replace: '_', subject: $field);
                $query->andWhere($field . ' = :' . $parameter)->setParameter(
                    key: $parameter,
                    value: $id,
                    type: UuidType::NAME,
                );
            }
        }

        match ($sorting) {
            ArticleSorting::ListedAtDesc => $query
                ->orderBy(sort: 'w.listedAt', order: 'DESC')
                ->addOrderBy(sort: 'w.id', order: 'DESC'),
            ArticleSorting::PriceAsc => $query->orderBy(
                sort: 'w.price',
                order: 'ASC',
            )->addOrderBy(sort: 'w.id', order: 'ASC'),
            ArticleSorting::PriceDesc => $query->orderBy(
                sort: 'w.price',
                order: 'DESC',
            )->addOrderBy(sort: 'w.id', order: 'DESC'),
        };

        /** @var ResultPage<Article> */
        return ResultPage::fromQuery(query: $query, page: $page, limit: $limit, fetchJoinCollection: true);
    }

    /** Including deleted articles. */
    public function findWithDetails(Uuid $id): ?Article
    {
        return $this->detailQuery()
            ->andWhere('w.id = :id')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findActiveWithDetails(Uuid $id): ?Article
    {
        return $this->detailQuery()
            ->andWhere('w.id = :id')
            ->andWhere('w.deletedAt IS NULL')
            ->setParameter(key: 'id', value: $id, type: UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * One query, including deleted and sold articles.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, Article> indexed by ID (RFC 4122)
     */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Article> $articles */
        $articles = $this->createQueryBuilder('w')
            ->addSelect('v', 'm', 'h', 'f')
            ->join(join: 'w.productVersion', alias: 'v')
            ->join(join: 'v.productModel', alias: 'm')
            ->join(join: 'm.manufacturer', alias: 'h')
            ->join(join: 'w.color', alias: 'f')
            ->andWhere('w.id IN (:ids)')
            ->setParameter(
                key: 'ids',
                value: array_map(callback: static fn (Uuid $id): string => $id->toRfc4122(), array: $ids),
                type: ArrayParameterType::STRING,
            )
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($articles as $article) {
            $byId[$article->getId()->toRfc4122()] = $article;
        }

        return $byId;
    }

    private function detailQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('w')
            ->addSelect('v', 'm', 'h', 't', 'f', 'ew', 'e')
            ->join(join: 'w.productVersion', alias: 'v')
            ->join(join: 'v.productModel', alias: 'm')
            ->join(join: 'm.manufacturer', alias: 'h')
            ->join(join: 'm.productType', alias: 't')
            ->join(join: 'w.color', alias: 'f')
            ->leftJoin(join: 'w.attributeValues', alias: 'ew')
            ->leftJoin(join: 'ew.productAttribute', alias: 'e');
    }
}
