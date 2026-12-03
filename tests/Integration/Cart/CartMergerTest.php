<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cart;

use App\Cart\CartMergerInterface;
use App\Cart\CustomerCart;
use App\Cart\RejectionReason;
use App\Cart\SessionCartItem;
use App\Entity\Customer;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class CartMergerTest extends KernelTestCase
{
    public function testSessionSnapshotAndTimestampAreMergedAndShowShowsDeviation(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne(['price' => 1500]);
        $addedAt = new \DateTimeImmutable('2026-03-01 12:00:00');

        $result = $this->merger()->merge($customer, [new SessionCartItem($article->getId(), 1000, $addedAt)]);

        self::assertEquals([$article->getId()], $result->merged);
        self::assertFalse($result->hasRejections());
        $row = $this->connection()->fetchAssociative(
            'SELECT p.price_snapshot, p.added_at FROM cart_item p '
            . 'JOIN cart k ON k.id = p.cart_id WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
        self::assertIsArray($row);
        self::assertSame(1000, $row['price_snapshot']);
        self::assertSame('2026-03-01 12:00:00', $row['added_at']);

        $this->em()->clear();
        $view = self::getContainer()->get(CustomerCart::class)->show($customer);
        self::assertSame(1000, $view->items[0]->priceSnapshot);
        self::assertSame(1500, $view->items[0]->currentPrice);
        self::assertTrue($view->items[0]->priceChanged);
    }

    public function testExistingArticleStaysUnchangedAndCountsAsMerged(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne(['price' => 1500]);
        CartFactory::new()->forCustomer($customer)->withArticles($article)->withSnapshot(1200)->create();

        $result = $this->merger()->merge($customer, [
            new SessionCartItem($article->getId(), 900, new \DateTimeImmutable('2026-03-01')),
        ]);

        self::assertEquals([$article->getId()], $result->merged);
        self::assertSame(1, $this->itemCount($customer));
        self::assertSame(
            1200,
            $this->connection()->fetchOne('SELECT price_snapshot FROM cart_item'),
        );
    }

    public function testUnknownAndDeletedArticlesAreRejectedAsNotFound(): void
    {
        $customer = CustomerFactory::createOne();
        $deleted = ArticleFactory::new()->deleted()->create();
        $unknown = Uuid::v7();

        $result = $this->merger()->merge($customer, [
            $this->item($deleted->getId()),
            $this->item($unknown),
        ]);

        self::assertSame([], $result->merged);
        self::assertCount(2, $result->rejected);
        foreach ($result->rejected as $rejection) {
            self::assertSame(RejectionReason::NotFound, $rejection->reason);
        }
        self::assertSame(0, $this->itemCount($customer));
    }

    public function testSoldArticleIsRejectedAsSold(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::new()->sold()->create();

        $result = $this->merger()->merge($customer, [$this->item($article->getId())]);

        self::assertCount(1, $result->rejected);
        self::assertSame(RejectionReason::Sold, $result->rejected[0]->reason);
        self::assertTrue($result->rejected[0]->articleId->equals($article->getId()));
    }

    public function testReservedArticleIsMerged(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::new()->reserved()->create();

        $result = $this->merger()->merge($customer, [$this->item($article->getId())]);

        self::assertCount(1, $result->merged);
        self::assertSame(1, $this->itemCount($customer));
    }

    public function testLimitMergesInSessionOrderUpTo50AndRejectsRest(): void
    {
        $customer = CustomerFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles(...ArticleFactory::createMany(48))->create();
        $newArticle = ArticleFactory::createMany(4);

        $result = $this->merger()->merge(
            $customer,
            array_map(fn ($w): SessionCartItem => $this->item($w->getId()), $newArticle),
        );

        self::assertEquals([$newArticle[0]->getId(), $newArticle[1]->getId()], $result->merged);
        self::assertCount(2, $result->rejected);
        self::assertSame(RejectionReason::LimitReached, $result->rejected[0]->reason);
        self::assertTrue($result->rejected[0]->articleId->equals($newArticle[2]->getId()));
        self::assertTrue($result->rejected[1]->articleId->equals($newArticle[3]->getId()));
        self::assertSame(50, $this->itemCount($customer));
    }

    public function testDuplicateEntriesCreateNoDuplicate(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();

        $result = $this->merger()->merge($customer, [
            $this->item($article->getId()),
            $this->item($article->getId()),
        ]);

        self::assertCount(1, $result->merged);
        self::assertSame([], $result->rejected);
        self::assertSame(1, $this->itemCount($customer));
    }

    public function testEmptyListCreatesNoCart(): void
    {
        $result = $this->merger()->merge(CustomerFactory::createOne(), []);

        self::assertSame([], $result->merged);
        self::assertFalse($result->hasRejections());
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM cart'));
    }

    private function item(Uuid $articleId): SessionCartItem
    {
        return new SessionCartItem($articleId, 1000, new \DateTimeImmutable('2026-03-01 12:00:00'));
    }

    private function merger(): CartMergerInterface
    {
        return self::getContainer()->get(CartMergerInterface::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function itemCount(Customer $customer): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM cart_item p JOIN cart k ON k.id = p.cart_id '
            . 'WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
    }
}
