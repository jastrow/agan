<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\OrderFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class ArticleOptimisticLockingTest extends KernelTestCase
{
    use Factories;

    public function testSecondWriteWithStaleRevisionFails(): void
    {
        $article = ArticleFactory::createOne();
        $id = $article->getId();
        $em = $this->em();
        $em->clear();
        $loaded = $em->find(Article::class, $id);
        self::assertInstanceOf(Article::class, $loaded);
        $order = OrderFactory::createOne();

        $this->incrementRevision($id->toRfc4122());
        $loaded->reserve($order, new \DateTimeImmutable('2026-05-01 13:00:00'));

        $this->expectException(OptimisticLockException::class);
        $em->flush();
    }

    public function testRevisionIncreasesOnChange(): void
    {
        $article = ArticleFactory::createOne();
        $em = $this->em();
        self::assertSame(1, $article->getRevision());

        $article->reserve(OrderFactory::createOne(), new \DateTimeImmutable('2026-05-01 13:00:00'));
        $em->flush();

        self::assertSame(2, $article->getRevision());
    }

    public function testChangeOnlyOnAttributeValueIncreasesRevision(): void
    {
        $productType = ProductTypeFactory::createOne();
        $productAttribute = ProductAttributeFactory::new()->integer('GB')->create(['productType' => $productType]);
        $productModel = ProductModelFactory::createOne(['productType' => $productType]);
        $article = ArticleFactory::new()
            ->withAttributeValue($productAttribute, 128)
            ->create(['productVersion' => ProductVersionFactory::createOne(['productModel' => $productModel])]);
        $em = $this->em();
        $revision = $article->getRevision();

        $article->setAttributeValue($productAttribute, 256, new \DateTimeImmutable('2026-05-01'));
        $em->flush();

        self::assertSame($revision + 1, $article->getRevision());
    }

    public function testFindWithStaleRevisionThrowsOptimisticLockException(): void
    {
        $article = ArticleFactory::createOne();
        $id = $article->getId();
        $stale = $article->getRevision();
        $this->incrementRevision($id->toRfc4122());
        $em = $this->em();
        $em->clear();

        $this->expectException(OptimisticLockException::class);
        $em->find(Article::class, $id, LockMode::OPTIMISTIC, $stale);
    }

    private function incrementRevision(string $id): void
    {
        $this->em()->getConnection()->executeStatement(
            'UPDATE article SET revision = revision + 1 WHERE id = ?',
            [$id],
        );
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
