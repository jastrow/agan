<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order;

use App\Article\ArticleCondition;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\Order;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use App\Order\ReservationRule;
use App\Order\UnavailabilityReason;
use PHPUnit\Framework\TestCase;

final class ReservationRuleTest extends TestCase
{
    private const string NOW = '2026-06-15 10:00:00';

    public function testFreeArticleIsReservable(): void
    {
        self::assertNull($this->rule()->evaluate($this->article(), $this->now(), null));
    }

    public function testUnknownArticleHasReasonUnknown(): void
    {
        self::assertSame(UnavailabilityReason::Unknown, $this->rule()->evaluate(null, $this->now(), null));
    }

    public function testDeletedArticleHasReasonDeleted(): void
    {
        $article = $this->article();
        $article->markDeleted($this->now());

        self::assertSame(UnavailabilityReason::Deleted, $this->rule()->evaluate($article, $this->now(), null));
    }

    public function testSoldArticleHasReasonSold(): void
    {
        $article = $this->article();
        $article->markSold(new Order(null, $this->now()), $this->now());

        self::assertSame(UnavailabilityReason::Sold, $this->rule()->evaluate($article, $this->now(), null));
    }

    public function testArticleActivelyReservedByOtherHasReasonReserved(): void
    {
        $article = $this->article();
        $article->reserve(new Order(null, $this->now()), $this->now()->modify('+1 second'));

        self::assertSame(UnavailabilityReason::Reserved, $this->rule()->evaluate($article, $this->now(), null));
    }

    public function testReservationOfOwnOldOrderCountsAsFree(): void
    {
        $oldOrder = new Order(null, $this->now());
        $article = $this->article();
        $article->reserve($oldOrder, $this->now()->modify('+10 minutes'));

        self::assertNull($this->rule()->evaluate($article, $this->now(), $oldOrder));
    }

    public function testReservationOfAnotherOrderStaysTakenEvenWithOwnOldOrder(): void
    {
        $article = $this->article();
        $article->reserve(new Order(null, $this->now()), $this->now()->modify('+10 minutes'));

        self::assertSame(
            UnavailabilityReason::Reserved,
            $this->rule()->evaluate($article, $this->now(), new Order(null, $this->now())),
        );
    }

    public function testExpiredForeignReservationIsFree(): void
    {
        $article = $this->article();
        $article->reserve(new Order(null, $this->now()), $this->now()->modify('-1 second'));

        self::assertNull($this->rule()->evaluate($article, $this->now(), null));
    }

    public function testReservationExpiringExactlyNowIsFree(): void
    {
        $article = $this->article();
        $article->reserve(new Order(null, $this->now()), $this->now());

        self::assertNull($this->rule()->evaluate($article, $this->now(), null));
    }

    private function rule(): ReservationRule
    {
        return new ReservationRule();
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW);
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
            $this->now(),
        );
    }
}
