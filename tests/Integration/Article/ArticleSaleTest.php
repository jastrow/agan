<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\ValidatedPersister;
use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\OrderFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Zenstruck\Foundry\Test\Factories;

final class ArticleSaleTest extends KernelTestCase
{
    use Factories;

    public function testSoldArticleWithoutOrderNotPersistable(): void
    {
        $article = ArticleFactory::new()->sold()->create();
        $this->setDbal($article, 'order_id = NULL');

        $this->assertNotPersistable($article, 'order');
    }

    public function testSoldArticleWithoutSoldAtNotPersistable(): void
    {
        $article = ArticleFactory::new()->sold()->create();
        $this->setDbal($article, 'sold_at = NULL');

        $this->assertNotPersistable($article, 'soldAt');
    }

    public function testUnsoldArticleWithOrderNotPersistable(): void
    {
        $order = OrderFactory::new()->completed()->create();
        $article = ArticleFactory::createOne();
        $this->setDbal($article, 'order_id = \'' . $order->getId()->toRfc4122() . '\'');

        $this->assertNotPersistable($article, 'order');
    }

    public function testSoldArticleStaysReadableWithOrderWithoutCustomer(): void
    {
        $order = OrderFactory::new()->completed()->create();
        $article = ArticleFactory::new()->sold($order)->create();
        $id = $article->getId();
        $em = $this->em();
        $em->clear();

        $loaded = $em->find(Article::class, $id);

        self::assertInstanceOf(Article::class, $loaded);
        self::assertTrue($loaded->isSold());
        self::assertEquals($order->getId(), $loaded->getOrderId());
    }

    private function assertNotPersistable(Article $article, string $fieldPath): void
    {
        $em = $this->em();
        $id = $article->getId();
        $em->clear();
        $loaded = $em->find(Article::class, $id);
        self::assertInstanceOf(Article::class, $loaded);

        try {
            self::getContainer()->get(ValidatedPersister::class)->persist($loaded);
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            $paths = [];
            foreach ($exception->getViolations() as $violation) {
                $paths[] = $violation->getPropertyPath();
            }
            self::assertContains($fieldPath, $paths);
        }
    }

    private function setDbal(Article $article, string $assignment): void
    {
        $this->em()->getConnection()->executeStatement(
            'UPDATE article SET ' . $assignment . ' WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
