<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Article;
use App\Entity\Order;
use App\Order\Buyer;
use App\Order\OrderCanceler;
use App\Order\OrderCompleter;
use App\Order\OrderItemInput;
use App\Order\OrderStarter;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/** Fetches the order services from the container. */
trait OrderServicesTrait
{
    private function starter(): OrderStarter
    {
        return self::getContainer()->get(OrderStarter::class);
    }

    private function startOrder(Buyer $buyer, Article ...$articles): Order
    {
        return $this->starter()->start($buyer, array_map(
            static fn (Article $article): OrderItemInput => new OrderItemInput($article->getId(), $article->getPrice()),
            array_values($articles),
        ));
    }

    private function completer(): OrderCompleter
    {
        return self::getContainer()->get(OrderCompleter::class);
    }

    private function canceler(): OrderCanceler
    {
        return self::getContainer()->get(OrderCanceler::class);
    }

    /** @return array{reserved_by_id: ?string, reserved_until: ?string, sold: bool, sold_at: ?string, order_id: ?string} */
    private function articleRow(Article $article): array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT reserved_by_id, reserved_until, sold, sold_at, order_id FROM article WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
        self::assertIsArray($row);

        return [
            'reserved_by_id' => $row['reserved_by_id'],
            'reserved_until' => $row['reserved_until'],
            'sold' => (bool) $row['sold'],
            'sold_at' => $row['sold_at'],
            'order_id' => $row['order_id'],
        ];
    }

    /** @return array{status: string, completed_at: ?string, total: int} */
    private function orderRow(Order $order): array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT status, completed_at, total FROM orders WHERE id = ?',
            [$order->getId()->toRfc4122()],
        );
        self::assertIsArray($row);

        return [
            'status' => $row['status'],
            'completed_at' => $row['completed_at'],
            'total' => (int) $row['total'],
        ];
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
