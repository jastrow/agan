<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cart;

use App\Article\ArticleSold;
use App\Cart\AddToCartResult;
use App\Cart\CustomerCart;
use App\Cart\Exception\ArticleNotFound;
use App\Cart\Exception\CartFull;
use App\Entity\Article;
use App\Entity\Customer;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class CustomerCartTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    public function testFirstAddCreatesCartWithSnapshot(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne(['price' => 12345]);

        $result = $this->service()->add($customer, $article->getId());

        self::assertSame(AddToCartResult::Added, $result);
        $row = $this->connection()->fetchAssociative(
            'SELECT p.price_snapshot, p.added_at FROM cart_item p '
            . 'JOIN cart k ON k.id = p.cart_id WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
        self::assertIsArray($row);
        self::assertSame(12345, $row['price_snapshot']);
        self::assertSame('2026-06-15 10:00:00', $row['added_at']);
    }

    public function testAddingSetsNoReservationOnArticle(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();

        $this->service()->add($customer, $article->getId());

        $row = $this->connection()->fetchAssociative(
            'SELECT reserved_by_id, reserved_until FROM article WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
        self::assertSame(['reserved_by_id' => null, 'reserved_until' => null], $row);
    }

    public function testAddingAgainIsAlreadyPresentWithoutDuplicate(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $this->service()->add($customer, $article->getId());

        $result = $this->service()->add($customer, $article->getId());

        self::assertSame(AddToCartResult::AlreadyPresent, $result);
        self::assertSame(1, $this->itemCount($customer));
    }

    public function testAlreadyContainedMeanwhileSoldArticleIsAlreadyPresent(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($article)->create();
        $article->markSold(OrderFactory::new()->completed()->create(), new \DateTimeImmutable('2026-01-02'));
        $this->em()->flush();

        $result = $this->service()->add($customer, $article->getId());

        self::assertSame(AddToCartResult::AlreadyPresent, $result);
    }

    public function testSoldArticleIsRejected(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::new()->sold()->create();

        $this->expectException(ArticleSold::class);

        $this->service()->add($customer, $article->getId());
    }

    public function testDeletedArticleIsRejected(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::new()->deleted()->create();

        $this->expectException(ArticleNotFound::class);

        $this->service()->add($customer, $article->getId());
    }

    public function testUnknownArticleIsRejected(): void
    {
        $this->expectException(ArticleNotFound::class);

        $this->service()->add(CustomerFactory::createOne(), Uuid::v7());
    }

    public function testFiftyFirstArticleLeadsToCartFullWithoutChange(): void
    {
        $customer = CustomerFactory::createOne();
        $articles = ArticleFactory::createMany(50);
        CartFactory::new()->forCustomer($customer)->withArticles(...$articles)->create();
        $further = ArticleFactory::createOne();

        try {
            $this->service()->add($customer, $further->getId());
            self::fail('WarenkorbVoll erwartet.');
        } catch (CartFull) {
            self::assertSame(50, $this->itemCount($customer));
        }
    }

    public function testPriceChangeDoesNotChangeSnapshotAndIsShown(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne(['price' => 1000]);
        $this->service()->add($customer, $article->getId());
        $this->connection()->executeStatement(
            'UPDATE article SET price = 1500 WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
        $this->em()->clear();

        $view = $this->service()->show($customer);

        self::assertSame(1000, $view->items[0]->priceSnapshot);
        self::assertSame(1500, $view->items[0]->currentPrice);
        self::assertTrue($view->items[0]->priceChanged);
        self::assertSame(1000, $view->total);
    }

    public function testViewShowsSoldArticleUnavailableAndNotInTotal(): void
    {
        $customer = CustomerFactory::createOne();
        $free = ArticleFactory::createOne(['price' => 1000]);
        $gone = ArticleFactory::createOne(['price' => 2000]);
        CartFactory::new()->forCustomer($customer)->withArticles($free, $gone)->create();
        $gone->markSold(OrderFactory::new()->completed()->create(), new \DateTimeImmutable('2026-01-02'));
        $this->em()->flush();
        $this->em()->clear();

        $view = $this->service()->show($customer);

        self::assertSame(2, $view->count);
        self::assertSame(1000, $view->total);
        self::assertCount(1, array_filter($view->items, static fn ($p): bool => !$p->available));
    }

    public function testViewMarksForeignAndOwnReservedArticles(): void
    {
        $customer = CustomerFactory::createOne();
        $other = ArticleFactory::new()->reserved()->create();
        $ownOrder = OrderFactory::new()->forCustomer($customer)->inProgress()->create();
        $ownArticle = ArticleFactory::new()->reserved($ownOrder)->create();
        $free = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($other, $ownArticle, $free)->create();
        $this->em()->clear();

        $byArticle = [];
        foreach ($this->service()->show($customer)->items as $item) {
            $byArticle[$item->articleId->toRfc4122()] = $item;
        }

        self::assertTrue($byArticle[$other->getId()->toRfc4122()]->reservedByOther);
        self::assertFalse($byArticle[$other->getId()->toRfc4122()]->inOwnOrder);
        self::assertFalse($byArticle[$ownArticle->getId()->toRfc4122()]->reservedByOther);
        self::assertTrue($byArticle[$ownArticle->getId()->toRfc4122()]->inOwnOrder);
        self::assertFalse($byArticle[$free->getId()->toRfc4122()]->reservedByOther);
        self::assertFalse($byArticle[$free->getId()->toRfc4122()]->inOwnOrder);
    }

    public function testRejectedAdditionDoesNotCloseEntityManager(): void
    {
        $customer = CustomerFactory::createOne();
        $sold = ArticleFactory::new()->sold()->create();
        $free = ArticleFactory::createOne();

        foreach ([$sold->getId(), Uuid::v7()] as $articleId) {
            try {
                $this->service()->add($customer, $articleId);
                self::fail('Ablehnung erwartet.');
            } catch (ArticleSold | ArticleNotFound) {
                self::assertTrue($this->em()->isOpen());
            }
        }

        self::assertSame(AddToCartResult::Added, $this->service()->add($customer, $free->getId()));
        self::assertSame(1, $this->itemCount($customer));
    }

    public function testFullCartDoesNotCloseEntityManager(): void
    {
        $customer = CustomerFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles(...ArticleFactory::createMany(50))->create();

        try {
            $this->service()->add($customer, ArticleFactory::createOne()->getId());
            self::fail('WarenkorbVoll erwartet.');
        } catch (CartFull) {
            self::assertTrue($this->em()->isOpen());
        }
    }

    public function testViewShowsDeletedArticleUnavailableAndNotInTotal(): void
    {
        $customer = CustomerFactory::createOne();
        $free = ArticleFactory::createOne(['price' => 1000]);
        $gone = ArticleFactory::createOne(['price' => 2000]);
        CartFactory::new()->forCustomer($customer)->withArticles($free, $gone)->create();
        $gone->markDeleted(new \DateTimeImmutable('2026-01-02'));
        $this->em()->flush();
        $this->em()->clear();

        $view = $this->service()->show($customer);

        self::assertSame(2, $view->count);
        self::assertSame(1000, $view->total);
        self::assertCount(1, array_filter($view->items, static fn ($p): bool => !$p->available));
    }

    public function testRemovingForeignItemReturnsFalse(): void
    {
        $ownCustomer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        $cart = CartFactory::new()->forCustomer($otherCustomer)->withArticles(ArticleFactory::createOne())->create();
        $item = $cart->getItems()->first();
        self::assertNotFalse($item);
        $itemId = $item->getId();

        self::assertFalse($this->service()->remove($ownCustomer, $itemId));
        self::assertSame(1, $this->itemCount($otherCustomer));
    }

    public function testRemovingOwnItemReturnsTrue(): void
    {
        $customer = CustomerFactory::createOne();
        $cart = CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();
        $item = $cart->getItems()->first();
        self::assertNotFalse($item);
        $itemId = $item->getId();

        self::assertTrue($this->service()->remove($customer, $itemId));
        self::assertSame(0, $this->itemCount($customer));
    }

    public function testClearingWithoutCartIsOk(): void
    {
        $customer = CustomerFactory::createOne();

        $this->service()->clear($customer);

        self::assertSame(0, $this->cartCount());
    }

    public function testClearingRemovesItems(): void
    {
        $customer = CustomerFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();

        $this->service()->clear($customer);

        self::assertSame(0, $this->itemCount($customer));
    }

    public function testShowWithoutCartCreatesNothing(): void
    {
        $view = $this->service()->show(CustomerFactory::createOne());

        self::assertSame([], $view->items);
        self::assertSame(0, $view->total);
        self::assertSame(0, $this->cartCount());
    }

    public function testShowLoadsSummaryWithoutLazyLoading(): void
    {
        $customer = CustomerFactory::createOne();
        $articles = ArticleFactory::createMany(5);
        CartFactory::new()->forCustomer($customer)->withArticles(...$articles)->create();
        $this->em()->clear();

        $view = $this->service()->show($customer);

        self::assertCount(5, $view->items);
        $uow = $this->em()->getUnitOfWork();
        foreach ($view->items as $item) {
            $article = $item->article;
            self::assertNotNull($article);
            $objects = [
                $article,
                $article->getProductVersion(),
                $article->getProductModel(),
                $article->getManufacturer(),
                $article->getColor(),
            ];
            foreach ($objects as $object) {
                self::assertFalse(
                    $uow->isUninitializedObject($object),
                    'Kurzinfo muss ohne Nachladen verfügbar sein.',
                );
            }
        }
    }

    public function testOwnWithoutCartIsNullAndCreatesNothing(): void
    {
        self::assertNull($this->service()->findOwn(CustomerFactory::createOne()));
        self::assertSame(0, $this->cartCount());
    }

    public function testOwnReturnsIdAndView(): void
    {
        $customer = CustomerFactory::createOne();
        $cart = CartFactory::new()
            ->forCustomer($customer)
            ->withArticles(ArticleFactory::createOne(['price' => 1000]))
            ->create();
        $this->em()->clear();

        $findOwn = $this->service()->findOwn($customer);

        self::assertNotNull($findOwn);
        self::assertTrue($cart->getId()->equals($findOwn->id));
        self::assertCount(1, $findOwn->view->items);
        self::assertSame(1000, $findOwn->view->total);
    }

    public function testOwnWithIdOfOtherOrUnknownIdIsNull(): void
    {
        $ownCustomer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        $ownCart = CartFactory::new()->forCustomer($ownCustomer)->create();
        $otherCart = CartFactory::new()->forCustomer($otherCustomer)->create();

        self::assertNull($this->service()->findOwnById($ownCustomer, $otherCart->getId()));
        self::assertNull($this->service()->findOwnById($ownCustomer, Uuid::v7()));
        $findOwn = $this->service()->findOwnById($ownCustomer, $ownCart->getId());
        self::assertNotNull($findOwn);
        self::assertTrue($ownCart->getId()->equals($findOwn->id));
    }

    public function testCreateNewTrueThenFalseSameId(): void
    {
        $customer = CustomerFactory::createOne();

        self::assertTrue($this->service()->create($customer));
        $first = $this->service()->findOwn($customer);
        self::assertFalse($this->service()->create($customer));
        $second = $this->service()->findOwn($customer);

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertTrue($first->id->equals($second->id));
        self::assertTrue($this->service()->belongsToCustomer($customer, $first->id));
        self::assertSame(1, $this->cartCount());
    }

    public function testCountCountsItemsWithoutCreatingCart(): void
    {
        $customer = CustomerFactory::createOne();
        self::assertSame(0, $this->service()->count($customer));
        self::assertSame(0, $this->cartCount());

        CartFactory::new()->forCustomer($customer)
            ->withArticles(ArticleFactory::createOne(), ArticleFactory::createOne())
            ->create();
        CartFactory::new()
            ->forCustomer(CustomerFactory::createOne())
            ->withArticles(ArticleFactory::createOne())
            ->create();

        self::assertSame(2, $this->service()->count($customer));
    }

    public function testCountIsZeroWithoutCart(): void
    {
        self::assertSame(0, $this->service()->count(CustomerFactory::createOne()));
    }

    public function testArticleIdsReturnsIdsInOrder(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($a, $b)->create();
        $this->em()->clear();

        $ids = $this->service()->articleIds($customer);

        self::assertCount(2, $ids);
        self::assertTrue($ids[0]->equals($a->getId()));
        self::assertTrue($ids[1]->equals($b->getId()));
        self::assertSame([], $this->service()->articleIds(CustomerFactory::createOne()));
    }

    public function testRemoveArticleRemovesItemOfArticle(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($a, $b)->create();
        $this->em()->clear();

        self::assertTrue($this->service()->removeArticle($customer, $a->getId()));

        $this->em()->clear();
        $ids = $this->service()->articleIds($customer);
        self::assertCount(1, $ids);
        self::assertTrue($ids[0]->equals($b->getId()));
        self::assertSame(1, $this->itemCount($customer));
    }

    public function testRemoveArticleReturnsFalseForArticleFromForeignCart(): void
    {
        $ownCustomer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        $own = ArticleFactory::createOne();
        $otherArticle = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($ownCustomer)->withArticles($own)->create();
        CartFactory::new()->forCustomer($otherCustomer)->withArticles($otherArticle)->create();
        $this->em()->clear();

        self::assertFalse($this->service()->removeArticle($ownCustomer, $otherArticle->getId()));
        self::assertFalse($this->service()->removeArticle(CustomerFactory::createOne(), $own->getId()));

        self::assertSame(1, $this->itemCount($otherCustomer));
        self::assertSame(1, $this->itemCount($ownCustomer));
    }

    private function service(): CustomerCart
    {
        return self::getContainer()->get(CustomerCart::class);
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

    private function cartCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM cart');
    }
}
