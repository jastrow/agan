<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cart;

use App\Article\ArticleCondition;
use App\Cart\View\CartViewBuilder;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\Order;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class CartViewBuilderTest extends TestCase
{
    public function testTotalOnlyFromSnapshotsOfAvailableItems(): void
    {
        $available = $this->article(1000);
        $sold = $this->article(2000);
        $sold->markSold($this->order(), new \DateTimeImmutable('2026-01-02'));
        $deleted = $this->article(4000);
        $deleted->markDeleted(new \DateTimeImmutable('2026-01-02'));

        $view = (new CartViewBuilder())->build([
            $this->entry($available, 1000),
            $this->entry($sold, 2000),
            $this->entry($deleted, 4000),
        ], $this->now(), null);

        self::assertSame(1000, $view->total);
        self::assertSame(3, $view->count);
        self::assertCount(3, $view->items);
        self::assertTrue($view->items[0]->available);
        self::assertFalse($view->items[1]->available);
        self::assertFalse($view->items[2]->available);
    }

    public function testReservedArticleIsAvailableAndInTotal(): void
    {
        $article = $this->article(1500);
        $article->reserve($this->order(), new \DateTimeImmutable('2026-01-01 01:00:00'));

        $view = (new CartViewBuilder())->build([$this->entry($article, 1500)], $this->now(), null);

        self::assertTrue($view->items[0]->available);
        self::assertSame(1500, $view->total);
    }

    public function testArticleReservedByOtherSetsReservedByOtherAndCountsInTotal(): void
    {
        $article = $this->article(1500);
        $article->reserve($this->order(), new \DateTimeImmutable('2026-01-01 01:00:00'));

        $view = (new CartViewBuilder())->build([$this->entry($article, 1500)], $this->now(), Uuid::v7());

        self::assertTrue($view->items[0]->reservedByOther);
        self::assertFalse($view->items[0]->inOwnOrder);
        self::assertTrue($view->items[0]->available);
        self::assertSame(1500, $view->total);
    }

    public function testArticleReservedByOtherWithoutOwnOrderIsReservedByOther(): void
    {
        $article = $this->article(1500);
        $article->reserve($this->order(), new \DateTimeImmutable('2026-01-01 01:00:00'));

        $view = (new CartViewBuilder())->build([$this->entry($article, 1500)], $this->now(), null);

        self::assertTrue($view->items[0]->reservedByOther);
        self::assertFalse($view->items[0]->inOwnOrder);
    }

    public function testArticleInOwnOrderSetsInOwnOrder(): void
    {
        $article = $this->article(1500);
        $own = $this->order();
        $article->reserve($own, new \DateTimeImmutable('2026-01-01 01:00:00'));

        $view = (new CartViewBuilder())->build([$this->entry($article, 1500)], $this->now(), $own->getId());

        self::assertTrue($view->items[0]->inOwnOrder);
        self::assertFalse($view->items[0]->reservedByOther);
        self::assertSame(1500, $view->total);
    }

    public function testExpiredReservationSetsNoFlag(): void
    {
        $article = $this->article(1500);
        $own = $this->order();
        $article->reserve($own, new \DateTimeImmutable('2025-12-31 23:00:00'));

        $otherView = (new CartViewBuilder())->build([$this->entry($article, 1500)], $this->now(), Uuid::v7());
        $ownView = (new CartViewBuilder())->build([$this->entry($article, 1500)], $this->now(), $own->getId());

        foreach ([$otherView, $ownView] as $view) {
            self::assertFalse($view->items[0]->reservedByOther);
            self::assertFalse($view->items[0]->inOwnOrder);
        }
    }

    public function testUnreservedArticleHasNoFlags(): void
    {
        $entry = $this->entry($this->article(100), 100);
        $view = (new CartViewBuilder())->build([$entry], $this->now(), Uuid::v7());

        self::assertFalse($view->items[0]->reservedByOther);
        self::assertFalse($view->items[0]->inOwnOrder);
    }

    public function testPriceChangeShowsCurrentPriceAndKeepsSnapshotInTotal(): void
    {
        $article = $this->article(1200);

        $entries = [$this->entry($article, 1000), $this->entry($this->article(500), 500)];
        $view = (new CartViewBuilder())->build($entries, $this->now(), null);

        self::assertSame(1000, $view->items[0]->priceSnapshot);
        self::assertSame(1200, $view->items[0]->currentPrice);
        self::assertTrue($view->items[0]->priceChanged);
        self::assertFalse($view->items[1]->priceChanged);
        self::assertSame(1500, $view->total);
    }

    public function testUnknownArticleHasNoCurrentPriceAndIsUnavailable(): void
    {
        $view = (new CartViewBuilder())->build([
            [
                'itemId' => null,
                'articleId' => Uuid::v7(),
                'snapshot' => 700,
                'addedAt' => new \DateTimeImmutable('2026-01-01'),
                'article' => null,
            ],
        ], $this->now(), null);

        $item = $view->items[0];
        self::assertNull($item->itemId);
        self::assertNull($item->currentPrice);
        self::assertNull($item->article);
        self::assertFalse($item->priceChanged);
        self::assertFalse($item->available);
        self::assertSame(0, $view->total);
    }

    public function testEmptyListYieldsEmptyView(): void
    {
        $view = (new CartViewBuilder())->build([], $this->now(), null);

        self::assertSame([], $view->items);
        self::assertSame(0, $view->total);
        self::assertSame(0, $view->count);
    }

    /**
     * @return array{itemId: ?Uuid, articleId: Uuid, snapshot: int, addedAt: \DateTimeImmutable, article: ?Article}
     */
    private function entry(Article $article, int $snapshot): array
    {
        return [
            'itemId' => Uuid::v7(),
            'articleId' => $article->getId(),
            'snapshot' => $snapshot,
            'addedAt' => new \DateTimeImmutable('2026-01-01'),
            'article' => $article,
        ];
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-01-01 00:00:00');
    }

    private function article(int $price): Article
    {
        return new Article(
            new ProductVersion(
                new ProductModel(new Manufacturer('Apple'), new ProductType('Smartphone'), 'iPhone'),
                '13',
            ),
            new Color('Schwarz'),
            ArticleCondition::Good,
            $price,
            'Beschreibung',
            new \DateTimeImmutable('2026-01-01'),
        );
    }

    private function order(): Order
    {
        return new Order(null, new \DateTimeImmutable('2026-01-01'));
    }
}
