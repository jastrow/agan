<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Cart\Exception\CartFull;
use App\Entity\Article;
use App\Entity\Customer;
use App\Entity\Order;
use App\Order\Buyer;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\CartEmpty;
use App\Order\Exception\OrderConflict;
use App\Order\OrderItemInput;
use App\Order\OrderStarter;
use App\Order\OrderStatus;
use App\Order\ReservationRule;
use App\Order\UnavailabilityReason;
use App\Repository\ArticleRepository;
use App\Repository\CartRepository;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class OrderStarterTest extends KernelTestCase
{
    use OrderServicesTrait;
    use ClockSensitiveTrait;

    private const string NOW = '2026-06-15 10:00:00';

    protected function setUp(): void
    {
        self::mockTime(self::NOW);
    }

    public function testStartReservesAllArticlesForSixtyMinutesWithTheNewOrder(): void
    {
        $customer = CustomerFactory::createOne();
        $articles = ArticleFactory::createMany(3);

        $order = $this->startOrderWith(Buyer::customer($customer), ...$this->inputs(...$articles));

        self::assertSame(OrderStatus::InProgress, $order->getStatus());
        self::assertSame($customer->getId()->toRfc4122(), $order->getCustomer()?->getId()->toRfc4122());
        self::assertCount(3, $order->getItems());
        self::assertEquals(new \DateTimeImmutable('2026-06-15 11:00:00'), $order->getExpiresAt());
        foreach ($articles as $article) {
            $row = $this->articleRow($article);
            self::assertSame($order->getId()->toRfc4122(), $row['reserved_by_id']);
            self::assertSame('2026-06-15 11:00:00', $row['reserved_until']);
        }
        self::assertSame(1, $this->orderCount());
    }

    public function testGuestStartWithoutCustomerReservesArticles(): void
    {
        $article = ArticleFactory::createOne();

        $order = $this->startOrderWith(Buyer::guest(null), ...$this->inputs($article));

        self::assertNull($order->getCustomer());
        self::assertSame($order->getId()->toRfc4122(), $this->articleRow($article)['reserved_by_id']);
    }

    public function testDuplicateInputsAreMergedIntoOneItem(): void
    {
        $article = ArticleFactory::createOne();

        $order = $this->startOrderWith(
            Buyer::guest(null),
            new OrderItemInput($article->getId(), 1000),
            new OrderItemInput($article->getId(), 1000),
        );

        self::assertCount(1, $order->getItems());
    }

    public function testEmptyInputThrowsCartEmptyAndReservesNothing(): void
    {
        $customer = CustomerFactory::createOne();

        try {
            $this->startOrderWith(Buyer::customer($customer));
            self::fail('WarenkorbLeer erwartet.');
        } catch (CartEmpty) {
            self::assertSame(0, $this->orderCount());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonReservableArticles(): iterable
    {
        yield 'unbekannt' => ['unbekannt'];
        yield 'geloescht' => ['geloescht'];
        yield 'verkauft' => ['verkauft'];
        yield 'gesperrt' => ['gesperrt'];
    }

    #[DataProvider('nonReservableArticles')]
    public function testOneNonReservableArticlePreventsAnyReservation(string $grund): void
    {
        $customer = CustomerFactory::createOne();
        $free = ArticleFactory::createOne();
        $unknownId = Uuid::v7();
        $problem = match ($grund) {
            'geloescht' => ArticleFactory::new()->deleted()->create(),
            'verkauft' => ArticleFactory::new()->sold()->create(),
            'gesperrt' => ArticleFactory::new()->reserved()->create(),
            default => null,
        };
        $problemId = $problem?->getId() ?? $unknownId;
        $ordersBefore = $this->orderCount();

        try {
            $this->startOrderWith(
                Buyer::customer($customer),
                new OrderItemInput($free->getId(), 1000),
                new OrderItemInput($problemId, 1000),
            );
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (ArticlesNotOrderable $e) {
            self::assertCount(1, $e->getArticles());
            self::assertTrue($e->getArticles()[0]['articleId']->equals($problemId));
            self::assertSame(UnavailabilityReason::from($grund), $e->getArticles()[0]['reason']);
            self::assertSame(
                [['wareId' => $problemId->toRfc4122(), 'grund' => $grund]],
                $e->getProblemExtensions()['waren'],
            );
        }

        self::assertNull($this->articleRow($free)['reserved_by_id']);
        self::assertSame($ordersBefore, $this->orderCount());
    }

    public function testEntityManagerStaysOpenAfterBusinessRejection(): void
    {
        $customer = CustomerFactory::createOne();

        try {
            $this->startOrderWith(Buyer::customer($customer), new OrderItemInput(Uuid::v7(), 1000));
        } catch (ArticlesNotOrderable) {
        }

        self::assertTrue($this->em()->isOpen());
    }

    public function testExpiredForeignReservationIsReservable(): void
    {
        $expired = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 09:59:59'))->create();

        $order = $this->startOrderWith(Buyer::guest(null), ...$this->inputs($expired));

        self::assertSame($order->getId()->toRfc4122(), $this->articleRow($expired)['reserved_by_id']);
    }

    public function testOrderPriceIsCurrentPriceAndCartPriceStaysStored(): void
    {
        $article = ArticleFactory::createOne(['price' => 1500]);

        $order = $this->startOrderWith(Buyer::guest(null), new OrderItemInput($article->getId(), 1000));

        $item = $order->getItems()->first();
        self::assertNotFalse($item);
        self::assertSame(1500, $item->getPrice());
        self::assertSame(1000, $item->getCartPrice());
        self::assertSame(1500, $order->getTotal());
    }

    public function testFiftyArticlesAreAllowed(): void
    {
        $order = $this->startOrderWith(Buyer::guest(null), ...$this->inputs(...ArticleFactory::createMany(50)));

        self::assertCount(50, $order->getItems());
    }

    public function testFiftyOneArticlesAreRejectedWithoutReservation(): void
    {
        $articles = ArticleFactory::createMany(51);

        try {
            $this->startOrderWith(Buyer::guest(null), ...$this->inputs(...$articles));
            self::fail('WarenkorbVoll erwartet.');
        } catch (CartFull) {
            self::assertSame(0, $this->orderCount());
            self::assertNull($this->articleRow($articles[0])['reserved_by_id']);
        }
    }

    public function testRestartCancelsOldInProgressOrderAndReservesAnew(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $oldOrder = $this->startOrderWith(Buyer::customer($customer), ...$this->inputs($a, $b));

        $newOrder = $this->startOrderWith(Buyer::customer($customer), ...$this->inputs($a));

        self::assertFalse($oldOrder->getId()->equals($newOrder->getId()));
        self::assertSame(OrderStatus::Canceled, $oldOrder->getStatus());
        self::assertSame($newOrder->getId()->toRfc4122(), $this->articleRow($a)['reserved_by_id']);
        self::assertNull($this->articleRow($b)['reserved_by_id']);
        self::assertSame(1, $this->inProgressOrderCount($customer));
    }

    public function testRestartWithConflictKeepsOldOrder(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $oldOrder = $this->startOrderWith(Buyer::customer($customer), ...$this->inputs($a));
        $other = ArticleFactory::new()->reserved()->create();

        try {
            $this->startOrderWith(Buyer::customer($customer), ...$this->inputs($a, $other));
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (ArticlesNotOrderable) {
            self::assertSame(OrderStatus::InProgress, $oldOrder->getStatus());
            self::assertSame($oldOrder->getId()->toRfc4122(), $this->articleRow($a)['reserved_by_id']);
            self::assertSame(1, $this->inProgressOrderCount($customer));
        }
    }

    public function testGuestRestartWithSessionIdCancelsOldOrder(): void
    {
        $a = ArticleFactory::createOne();
        $oldOrder = $this->startOrderWith(Buyer::guest(null), ...$this->inputs($a));

        $newOrder = $this->startOrderWith(Buyer::guest($oldOrder->getId()), ...$this->inputs($a));

        self::assertSame(OrderStatus::Canceled, $oldOrder->getStatus());
        self::assertSame($newOrder->getId()->toRfc4122(), $this->articleRow($a)['reserved_by_id']);
    }

    public function testGuestRestartIgnoresForeignOrderOfCustomer(): void
    {
        $customer = CustomerFactory::createOne();
        $a = ArticleFactory::createOne();
        $customerOrder = $this->startOrderWith(Buyer::customer($customer), ...$this->inputs($a));

        try {
            $this->startOrderWith(Buyer::guest($customerOrder->getId()), ...$this->inputs($a));
            self::fail('WarenNichtBestellbar erwartet.');
        } catch (ArticlesNotOrderable) {
            self::assertSame(OrderStatus::InProgress, $customerOrder->getStatus());
        }
    }

    public function testStaleRevisionThrowsOrderConflictWithoutReservation(): void
    {
        $article = ArticleFactory::createOne();
        $other = OrderFactory::createOne();
        // The article is in the EntityManager with an old revision; a parallel request has meanwhile reserved it.
        $this->connection()->executeStatement(
            'UPDATE article SET revision = revision + 1, reserved_by_id = ?, reserved_until = ? WHERE id = ?',
            [$other->getId()->toRfc4122(), '2026-06-15 10:30:00', $article->getId()->toRfc4122()],
        );
        $ordersBefore = $this->orderCount();

        $this->expectException(OrderConflict::class);
        try {
            $this->startOrderWith(Buyer::guest(null), ...$this->inputs($article));
        } finally {
            self::assertSame($ordersBefore, $this->orderCount());
            $row = $this->articleRow($article);
            self::assertSame($other->getId()->toRfc4122(), $row['reserved_by_id']);
            self::assertSame('2026-06-15 10:30:00', $row['reserved_until']);
        }
    }

    /** @return list<OrderItemInput> */
    private function inputs(Article ...$articles): array
    {
        return array_map(
            static fn (Article $article): OrderItemInput => new OrderItemInput($article->getId(), $article->getPrice()),
            array_values($articles),
        );
    }

    private function startOrderWith(Buyer $buyer, OrderItemInput ...$inputs): Order
    {
        return $this->starter()->start($buyer, array_values($inputs));
    }

    private function orderCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    private function inProgressOrderCount(Customer $customer): int
    {
        return (int) $this->connection()->fetchOne(
            "SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status = 'in_bestellung'",
            [$customer->getId()->toRfc4122()],
        );
    }
}
