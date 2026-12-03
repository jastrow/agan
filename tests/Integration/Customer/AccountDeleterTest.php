<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer;

use App\Customer\AccountDeleter;
use App\Entity\Customer;
use App\Order\Buyer;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Integration\Order\OrderServicesTrait;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class AccountDeleterTest extends KernelTestCase
{
    use OrderServicesTrait;
    use ClockSensitiveTrait;

    public function testSoftDeleteClearsCartButKeepsTheRow(): void
    {
        $customer = CustomerFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();

        $this->deleter()->delete($customer);

        self::assertSame(0, $this->countCartItems($customer));
        self::assertSame(1, $this->countCarts($customer));
    }

    public function testForeignCartStaysUntouched(): void
    {
        $customer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();
        CartFactory::new()->forCustomer($otherCustomer)->withArticles(ArticleFactory::createOne())->create();

        $this->deleter()->delete($customer);

        self::assertSame(1, $this->countCartItems($otherCustomer));
    }

    public function testSoftDeleteCancelsInProgressOrderAndReleasesReservations(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), $article);

        $this->deleter()->delete($customer);

        self::assertSame('canceled', $this->orderRow($order)['status']);
        self::assertNull($this->articleRow($article)['reserved_by_id']);
        self::assertNull($this->articleRow($article)['reserved_until']);
    }

    public function testSoftDeleteLeavesCompletedOrdersUnchanged(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        $order = $this->startOrder(Buyer::customer($customer), $article);
        $this->completer()->complete(Buyer::customer($customer), $order->getId());

        $this->deleter()->delete($customer);

        self::assertSame('completed', $this->orderRow($order)['status']);
        self::assertTrue($this->articleRow($article)['sold']);
    }

    public function testSoftDeleteLeavesForeignInProgressOrderUntouched(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        $order = $this->startOrder(Buyer::customer($otherCustomer), ArticleFactory::createOne());

        $this->deleter()->delete($customer);

        self::assertSame('in_progress', $this->orderRow($order)['status']);
    }

    private function deleter(): AccountDeleter
    {
        return self::getContainer()->get(AccountDeleter::class);
    }

    private function countCarts(Customer $customer): int
    {
        return $this->countRows('SELECT COUNT(*) FROM cart WHERE customer_id = ?', $customer);
    }

    private function countCartItems(Customer $customer): int
    {
        return $this->countRows(
            'SELECT COUNT(*) FROM cart_item ci JOIN cart c ON c.id = ci.cart_id WHERE c.customer_id = ?',
            $customer,
        );
    }

    private function countRows(string $sql, Customer $customer): int
    {
        $connection = self::getContainer()->get(Connection::class);

        return (int) $connection->fetchOne($sql, [$customer->getId()->toRfc4122()]);
    }
}
