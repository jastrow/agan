<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Order\OrderStatus;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class OrderPersistenceTest extends KernelTestCase
{
    use Factories;

    public function testOrderWithItemsIsReadableFromDb(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne(['price' => 5000]);
        $order = OrderFactory::new()->forCustomer($customer)->create();
        $order->addItem($article, 5000, 4500);
        $em = $this->em();
        $em->flush();
        $id = $order->getId();
        $em->clear();

        $loaded = $em->find(Order::class, $id);

        self::assertInstanceOf(Order::class, $loaded);
        self::assertSame(OrderStatus::InProgress, $loaded->getStatus());
        self::assertSame(5000, $loaded->getTotal());
        self::assertEquals($customer->getId(), $loaded->getCustomer()?->getId());
        self::assertCount(1, $loaded->getItems());
        $item = $loaded->getItems()->first();
        self::assertInstanceOf(OrderItem::class, $item);
        self::assertSame(5000, $item->getPrice());
        self::assertSame(4500, $item->getCartPrice());
        self::assertEquals($article->getId(), $item->getArticle()->getId());
    }

    public function testGuestOrderWithoutCustomerIsPersistable(): void
    {
        $order = OrderFactory::createOne();
        $em = $this->em();
        $em->clear();

        $loaded = $em->find(Order::class, $order->getId());

        self::assertInstanceOf(Order::class, $loaded);
        self::assertNull($loaded->getCustomer());
    }

    public function testSecondItemOfSameArticlePerOrderViolatesUnique(): void
    {
        $article = ArticleFactory::createOne();
        $order = OrderFactory::createOne();
        $order->addItem($article, 100, 100);
        $em = $this->em();
        $em->flush();
        // Bypass the aggregate so that the database constraint takes effect.
        $em->persist(new OrderItem($order, $article, 100, 100));

        $this->expectException(UniqueConstraintViolationException::class);
        $em->flush();
    }

    public function testOrderTableHasNoPersonColumns(): void
    {
        self::bootKernel();
        $columns = array_map(
            static fn ($column): string => $column->getName(),
            $this->em()->getConnection()->createSchemaManager()->introspectTable('orders')->getColumns(),
        );

        self::assertEqualsCanonicalizing(
            ['id', 'customer_id', 'status', 'total', 'created_at', 'expires_at', 'completed_at'],
            $columns,
        );
    }

    public function testOrderItemsAreDeletedWithTheOrder(): void
    {
        $order = OrderFactory::createOne();
        $order->addItem(ArticleFactory::createOne(), 100, 100);
        $em = $this->em();
        $em->flush();
        $id = $order->getId()->toRfc4122();

        $em->getConnection()->executeStatement('DELETE FROM orders WHERE id = ?', [$id]);

        self::assertSame(
            0,
            (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM order_item WHERE order_id = ?', [$id]),
        );
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
