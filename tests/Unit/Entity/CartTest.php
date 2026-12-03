<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Article\ArticleCondition;
use App\Customer\Salutation;
use App\Entity\Article;
use App\Entity\Cart;
use App\Entity\Color;
use App\Entity\Customer;
use App\Entity\Manufacturer;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class CartTest extends TestCase
{
    private const string T0 = '2026-03-01 12:00:00';

    public function testAddStoresSnapshotAndTimestamp(): void
    {
        $cart = $this->cart();
        $article = $this->article();
        $at = new \DateTimeImmutable('2026-03-02 09:00:00');

        $item = $cart->add($article, 1234, $at);

        self::assertSame($article, $item->getArticle());
        self::assertSame(1234, $item->getPriceSnapshot());
        self::assertEquals($at, $item->getAddedAt());
        self::assertTrue($cart->contains($article->getId()));
        self::assertSame(1, $cart->itemCount());
    }

    public function testRemoveArticlesRemovesOnlyNamedItems(): void
    {
        $cart = $this->cart();
        $a = $this->article();
        $b = $this->article();
        $c = $this->article();
        foreach ([$a, $b, $c] as $article) {
            $cart->add($article, 100, new \DateTimeImmutable(self::T0));
        }

        $cart->removeArticles([$a->getId(), $c->getId(), Uuid::v7()]);

        self::assertSame(1, $cart->itemCount());
        self::assertTrue($cart->contains($b->getId()));
    }

    public function testDuplicateThrowsLogicException(): void
    {
        $cart = $this->cart();
        $article = $this->article();
        $cart->add($article, 100, new \DateTimeImmutable(self::T0));

        $this->expectException(\LogicException::class);
        $cart->add($article, 100, new \DateTimeImmutable(self::T0));
    }

    public function testOverLimitThrowsLogicException(): void
    {
        $cart = $this->cart();
        for ($i = 0; $i < Cart::MAX_ITEMS; ++$i) {
            $cart->add($this->article(), 100, new \DateTimeImmutable(self::T0));
        }
        self::assertSame(50, $cart->itemCount());

        $this->expectException(\LogicException::class);
        $cart->add($this->article(), 100, new \DateTimeImmutable(self::T0));
    }

    public function testRemoveForeignItemReturnsFalse(): void
    {
        $cart = $this->cart();
        $otherItem = $this->cart()->add($this->article(), 100, new \DateTimeImmutable(self::T0));
        $ownItem = $cart->add($this->article(), 100, new \DateTimeImmutable(self::T0));

        self::assertFalse($cart->remove($otherItem->getId()));
        self::assertFalse($cart->remove(Uuid::v7()));
        self::assertSame(1, $cart->itemCount());
        self::assertTrue($cart->remove($ownItem->getId()));
        self::assertSame(0, $cart->itemCount());
    }

    private function cart(): Cart
    {
        return new Cart(
            new Customer(
                'a@example.com',
                'hash',
                Salutation::from('herr'),
                'A',
                'B',
                new \DateTimeImmutable('1990-01-01'),
            ),
            new \DateTimeImmutable(self::T0),
        );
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
