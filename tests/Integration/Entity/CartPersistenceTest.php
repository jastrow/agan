<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Cart;
use App\Entity\CartItem;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CartPersistenceTest extends KernelTestCase
{
    public function testCartWithItemsIsReadableFromDb(): void
    {
        $article = ArticleFactory::createOne(['price' => 5000]);
        $cart = CartFactory::new()->withArticles($article)->withSnapshot(4500)->create();
        $id = $cart->getId();
        $em = $this->em();
        $em->clear();

        $loaded = $em->find(Cart::class, $id);

        self::assertInstanceOf(Cart::class, $loaded);
        self::assertSame(1, $loaded->itemCount());
        self::assertTrue($loaded->contains($article->getId()));
        $item = $loaded->getItems()->first();
        self::assertInstanceOf(CartItem::class, $item);
        self::assertSame(4500, $item->getPriceSnapshot());
    }

    public function testEachCustomerHasAtMostOneCart(): void
    {
        $customer = CustomerFactory::createOne();
        CartFactory::new()->forCustomer($customer)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        CartFactory::new()->forCustomer($customer)->create();
    }

    public function testEachArticleIsContainedAtMostOncePerCart(): void
    {
        $cart = CartFactory::createOne();
        $article = ArticleFactory::createOne();
        $cart->add($article, 100, new \DateTimeImmutable('2026-01-01'));
        $this->em()->flush();

        $row = $this->em()->getConnection()->fetchAssociative(
            'SELECT * FROM cart_item WHERE cart_id = ?',
            [$cart->getId()->toRfc4122()],
        );
        self::assertIsArray($row);
        $row['id'] = '0198a000-0000-7000-8000-000000000001';

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em()->getConnection()->insert('cart_item', $row);
    }

    public function testRemovedSameItemIsDeletedViaOrphanRemoval(): void
    {
        $cart = CartFactory::new()->withArticles(ArticleFactory::createOne())->create();
        $item = $cart->getItems()->first();
        self::assertNotFalse($item);
        $itemId = $item->getId();

        self::assertTrue($cart->remove($itemId));
        $this->em()->flush();
        $this->em()->clear();

        self::assertNull($this->em()->find(CartItem::class, $itemId));
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
