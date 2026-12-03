<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cart;

use App\Article\ArticleCondition;
use App\Article\ArticleSold;
use App\Cart\AddToCartRule;
use App\Cart\AddToCartVerdict;
use App\Cart\Exception\ArticleNotFound;
use App\Cart\Exception\CartFull;
use App\Cart\RejectionReason;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\Order;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use PHPUnit\Framework\TestCase;

final class AddToCartRuleTest extends TestCase
{
    public function testNewAvailableArticleIsAdded(): void
    {
        self::assertSame(AddToCartVerdict::Add, (new AddToCartRule())->evaluate($this->article(), false, 0));
    }

    public function testAlreadyContainedArticleIsAlreadyPresentEvenIfSoldDeletedOrFull(): void
    {
        $rule = new AddToCartRule();
        $sold = $this->article();
        $sold->markSold($this->order(), new \DateTimeImmutable('2026-01-02'));
        $deleted = $this->article();
        $deleted->markDeleted(new \DateTimeImmutable('2026-01-02'));

        self::assertSame(AddToCartVerdict::AlreadyPresent, $rule->evaluate($this->article(), true, 0));
        self::assertSame(AddToCartVerdict::AlreadyPresent, $rule->evaluate($sold, true, 1));
        self::assertSame(AddToCartVerdict::AlreadyPresent, $rule->evaluate($deleted, true, 1));
        self::assertSame(AddToCartVerdict::AlreadyPresent, $rule->evaluate(null, true, 1));
        self::assertSame(AddToCartVerdict::AlreadyPresent, $rule->evaluate($this->article(), true, 50));
    }

    public function testUnknownArticleIsNotFound(): void
    {
        self::assertSame(AddToCartVerdict::NotFound, (new AddToCartRule())->evaluate(null, false, 0));
    }

    public function testDeletedArticleIsNotFound(): void
    {
        $article = $this->article();
        $article->markDeleted(new \DateTimeImmutable('2026-01-02'));

        self::assertSame(AddToCartVerdict::NotFound, (new AddToCartRule())->evaluate($article, false, 0));
    }

    public function testSoldArticleIsSold(): void
    {
        $article = $this->article();
        $article->markSold($this->order(), new \DateTimeImmutable('2026-01-02'));

        self::assertSame(AddToCartVerdict::Sold, (new AddToCartRule())->evaluate($article, false, 0));
    }

    public function testReservedArticleIsAdded(): void
    {
        $article = $this->article();
        $article->reserve($this->order(), new \DateTimeImmutable('2026-01-01 01:00:00'));

        self::assertSame(AddToCartVerdict::Add, (new AddToCartRule())->evaluate($article, false, 0));
    }

    public function testFiftiethItemIsAllowedFiftyFirstIsNot(): void
    {
        $rule = new AddToCartRule();

        self::assertSame(AddToCartVerdict::Add, $rule->evaluate($this->article(), false, 49));
        self::assertSame(AddToCartVerdict::LimitReached, $rule->evaluate($this->article(), false, 50));
    }

    public function testRejectionReasons(): void
    {
        self::assertNull(AddToCartVerdict::Add->toRejectionReason());
        self::assertNull(AddToCartVerdict::AlreadyPresent->toRejectionReason());
        self::assertSame(RejectionReason::NotFound, AddToCartVerdict::NotFound->toRejectionReason());
        self::assertSame(RejectionReason::Sold, AddToCartVerdict::Sold->toRejectionReason());
        self::assertSame(RejectionReason::LimitReached, AddToCartVerdict::LimitReached->toRejectionReason());
        self::assertSame('nicht_gefunden', RejectionReason::NotFound->value);
        self::assertSame('verkauft', RejectionReason::Sold->value);
        self::assertSame('limit', RejectionReason::LimitReached->value);
    }

    public function testThrowsIfRejected(): void
    {
        AddToCartVerdict::Add->throwIfRejected();
        AddToCartVerdict::AlreadyPresent->throwIfRejected();

        foreach (
            [
            [AddToCartVerdict::NotFound, ArticleNotFound::class],
            [AddToCartVerdict::Sold, ArticleSold::class],
            [AddToCartVerdict::LimitReached, CartFull::class],
            ] as [$verdict, $exception]
        ) {
            try {
                $verdict->throwIfRejected();
                self::fail('Exception erwartet: ' . $exception);
            } catch (\Throwable $e) {
                self::assertInstanceOf($exception, $e);
            }
        }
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
            new \DateTimeImmutable('2026-01-01'),
        );
    }

    private function order(): Order
    {
        return new Order(null, new \DateTimeImmutable('2026-01-01'));
    }
}
