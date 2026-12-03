<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Article\ArticleCondition;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\Order;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use App\Order\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    private const string T0 = '2026-03-01 12:00:00';

    public function testNewOrderRunsSixtyMinutesAndStartsWithoutItems(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));

        self::assertSame(OrderStatus::InProgress, $order->getStatus());
        self::assertNull($order->getCustomer());
        self::assertSame(0, $order->getTotal());
        self::assertEquals(new \DateTimeImmutable(self::T0), $order->getCreatedAt());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 13:00:00'), $order->getExpiresAt());
        self::assertNull($order->getCompletedAt());
    }

    public function testTimestampsAreTruncatedToSeconds(): void
    {
        $order = new Order(null, new \DateTimeImmutable('2026-03-01 12:00:00.987654'));

        self::assertSame('000000', $order->getCreatedAt()->format('u'));
        self::assertSame('000000', $order->getExpiresAt()->format('u'));
    }

    public function testTotalConsistsOfOrderPricesNotCartPrices(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));

        $order->addItem($this->article(), 1200, 1000);
        $order->addItem($this->article(), 500, 500);

        self::assertSame(1700, $order->getTotal());
        self::assertCount(2, $order->getItems());
    }

    public function testSameArticleCannotBeAddedTwice(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));
        $article = $this->article();
        $order->addItem($article, 100, 100);

        $this->expectException(\LogicException::class);
        $order->addItem($article, 100, 100);
    }

    public function testMoreThanMaximumItemsAreRejected(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));
        for ($i = 0; $i < Order::MAX_ITEMS; ++$i) {
            $order->addItem($this->article(), 1, 1);
        }

        $this->expectException(\LogicException::class);
        $order->addItem($this->article(), 1, 1);
    }

    public function testIsExpiredFromExpiresAtInclusiveBoundary(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));

        self::assertFalse($order->isExpired(new \DateTimeImmutable('2026-03-01 12:59:59')));
        self::assertTrue($order->isExpired(new \DateTimeImmutable('2026-03-01 13:00:00')));
        self::assertTrue($order->isExpired(new \DateTimeImmutable('2026-03-01 13:00:01')));
    }

    public function testCancelReleasesOnlyOwnReservations(): void
    {
        $now = new \DateTimeImmutable(self::T0);
        $until = $now->modify('+60 minutes');
        $order = new Order(null, $now);
        $other = new Order(null, $now);
        $ownArticle = $this->article();
        $otherArticle = $this->article();
        $order->addItem($ownArticle, 100, 100);
        $order->addItem($otherArticle, 100, 100);
        $ownArticle->reserve($order, $until);
        $otherArticle->reserve($other, $until);

        $order->cancel($now->modify('+5 minutes'));

        self::assertSame(OrderStatus::Canceled, $order->getStatus());
        self::assertNull($ownArticle->getReservedBy());
        self::assertNull($ownArticle->getReservedUntil());
        self::assertSame($other, $otherArticle->getReservedBy());
        self::assertEquals($until, $otherArticle->getReservedUntil());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 12:05:00'), $order->getCompletedAt());
    }

    public function testCompleteSetsStatusCompletedAndCompletedAt(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));

        $order->complete(new \DateTimeImmutable('2026-03-01 12:10:00'));

        self::assertSame(OrderStatus::Completed, $order->getStatus());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 12:10:00'), $order->getCompletedAt());
    }

    public function testCompleteOnlyFromInProgress(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));
        $order->cancel(new \DateTimeImmutable(self::T0));

        $this->expectException(\LogicException::class);
        $order->complete(new \DateTimeImmutable(self::T0));
    }

    public function testCompleteTwiceThrows(): void
    {
        $order = new Order(null, new \DateTimeImmutable(self::T0));
        $order->complete(new \DateTimeImmutable(self::T0));

        $this->expectException(\LogicException::class);
        $order->complete(new \DateTimeImmutable(self::T0));
    }

    private function article(): Article
    {
        return new Article(
            new ProductVersion(
                new ProductModel(new Manufacturer('Apple'), new ProductType('Smartphone'), 'iPhone'),
                '13',
            ),
            new Color('Schwarz'),
            ArticleCondition::Good,
            1000,
            'Beschreibung',
            new \DateTimeImmutable(self::T0),
        );
    }
}
