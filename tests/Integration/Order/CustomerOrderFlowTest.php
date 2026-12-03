<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Order\CustomerOrderFlow;
use App\Order\Exception\CartEmpty;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The cart is read by the start service itself under the lock, never beforehand.
 * Real parallelism cannot be tested under dama (one transaction/connection);
 * what is verified is that the content comes from the database and not from the EntityManager.
 */
final class CustomerOrderFlowTest extends KernelTestCase
{
    use OrderServicesTrait;

    public function testStartReadsItemsFromCurrentDbStateAndNotFromIdentityMap(): void
    {
        $customer = CustomerFactory::createOne();
        $oldArticle = ArticleFactory::createOne();
        $newArticle = ArticleFactory::createOne();
        $cart = CartFactory::new()->forCustomer($customer)->withArticles($oldArticle)->create();
        // Cart including items lives in the EntityManager; the database changes behind its back.
        $this->connection()->executeStatement(
            'DELETE FROM cart_item WHERE cart_id = ?',
            [$cart->getId()->toRfc4122()],
        );
        $this->connection()->executeStatement(
            'INSERT INTO cart_item (id, cart_id, article_id, price_snapshot, added_at) '
            . 'VALUES (?, ?, ?, ?, ?)',
            [
                Uuid::v7()->toRfc4122(),
                $cart->getId()->toRfc4122(),
                $newArticle->getId()->toRfc4122(),
                4242,
                '2026-06-15 10:00:00',
            ],
        );

        $order = $this->flow()->start($customer);

        self::assertCount(1, $order->getItems());
        $item = $order->getItems()->first();
        self::assertNotFalse($item);
        self::assertSame($newArticle->getId()->toRfc4122(), $item->getArticle()->getId()->toRfc4122());
        self::assertSame(4242, $item->getCartPrice());
        self::assertSame($order->getId()->toRfc4122(), $this->articleRow($newArticle)['reserved_by_id']);
        self::assertNull($this->articleRow($oldArticle)['reserved_by_id']);
    }

    public function testEmptyDbCartIsRejectedDespiteFullIdentityMap(): void
    {
        $customer = CustomerFactory::createOne();
        $cart = CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();
        $this->connection()->executeStatement(
            'DELETE FROM cart_item WHERE cart_id = ?',
            [$cart->getId()->toRfc4122()],
        );

        $this->expectException(CartEmpty::class);
        $this->flow()->start($customer);
    }

    private function flow(): CustomerOrderFlow
    {
        return self::getContainer()->get(CustomerOrderFlow::class);
    }
}
